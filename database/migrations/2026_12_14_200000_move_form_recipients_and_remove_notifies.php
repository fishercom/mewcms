<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A form's default recipients now live on the form itself (Ajustes del Formulario), next to the
 * per-option ones. The "Cuentas de correo" module (cms_notifies) is removed: the addresses and
 * user emails of its active rows are copied to their form, its log history moves to Formularios,
 * and its menu entry, permissions and table go away.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('cms_forms', 'recipients')) {
            Schema::table('cms_forms', function (Blueprint $table): void {
                $table->text('recipients')->nullable()->after('info');
            });
        }

        if (Schema::hasTable('cms_notifies')) {
            $byForm = [];
            foreach (DB::table('cms_notifies')->where('active', true)->get() as $notify) {
                $emails = preg_split('/[\s,;]+/', (string) $notify->recipients) ?: [];
                if ($notify->user_id) {
                    $emails[] = (string) DB::table('users')->where('id', $notify->user_id)->value('email');
                }
                foreach ($emails as $email) {
                    if (filter_var(trim($email), FILTER_VALIDATE_EMAIL) !== false) {
                        $byForm[$notify->form_id][strtolower(trim($email))] = trim($email);
                    }
                }
            }
            foreach ($byForm as $formId => $emails) {
                DB::table('cms_forms')->where('id', $formId)->update(['recipients' => implode(', ', $emails)]);
            }
        }

        $moduleIds = DB::table('adm_modules')->where('route', 'notifies.index')->orWhere('url', '/admin/notifies')->pluck('id');
        if ($moduleIds->isNotEmpty()) {
            $events = DB::table('adm_events')->whereIn('module_id', $moduleIds)->get(['id', 'action_id']);

            // Keep the history: each log moves to Formularios' event for the same action
            $forms = DB::table('adm_modules')->where('route', 'forms.index')->value('id');
            foreach ($events as $event) {
                $target = $forms ? DB::table('adm_events')->where('module_id', $forms)->where('action_id', $event->action_id)->value('id') : null;
                if ($target) {
                    DB::table('adm_logs')->where('event_id', $event->id)->update(['event_id' => $target]);
                }
            }

            $eventIds = $events->pluck('id');
            DB::table('adm_permissions')->whereIn('event_id', $eventIds)->delete();
            DB::table('adm_events')->whereIn('id', $eventIds)->delete();
            DB::table('adm_modules')->whereIn('id', $moduleIds)->delete();
        }

        Schema::dropIfExists('cms_notifies');
    }

    public function down(): void
    {
        // The module is gone; the recipients stay on the forms
    }
};
