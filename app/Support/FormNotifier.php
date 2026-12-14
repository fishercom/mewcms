<?php

namespace App\Support;

use App\Mail\FormSubmissionMail;
use App\Models\CmsForm;
use App\Models\CmsFormField;
use App\Models\CmsNotify;
use App\Models\CmsRegister;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Emails a form submission. The recipients are the form's active notifications (their
 * addresses and user); a picked option with its own recipients replaces them. The sender is
 * always the site's mail sender (MAIL_FROM_*), the visitor's address only goes as Reply-To.
 */
class FormNotifier
{
    /**
     * @param  array<string, mixed>  $input  the submitted values by field alias
     */
    public static function send(CmsForm $form, CmsRegister $register, array $input): void
    {
        $recipients = self::recipients($form, $input);
        if ($recipients === []) {
            return;
        }

        try {
            Mail::to($recipients)->send(new FormSubmissionMail($form, self::rows($form, $input), $register->email ?: null));
        } catch (Throwable $exception) {
            // The submission is already stored: a mail failure must not lose it nor fail the visitor
            report($exception);
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<int, string>
     */
    public static function recipients(CmsForm $form, array $input): array
    {
        $byOption = [];
        foreach ($form->fields as $field) {
            if (! $field->active || ! in_array($field->type, ['select', 'radio', 'checkbox'], true)) {
                continue;
            }
            $picked = (array) ($input[$field->alias] ?? []);
            foreach (array_values($field->options ?? []) as $index => $option) {
                if (in_array($option, $picked, true)) {
                    $byOption = [...$byOption, ...CmsFormField::parseEmails($field->optionSettings($index)['recipients'] ?? null)];
                }
            }
        }

        $emails = $byOption !== [] ? $byOption : self::defaultRecipients($form);

        return collect($emails)
            ->filter(fn (string $email): bool => filter_var($email, FILTER_VALIDATE_EMAIL) !== false)
            ->unique(fn (string $email): string => strtolower($email))
            ->values()
            ->all();
    }

    /**
     * @return array<int, string>
     */
    private static function defaultRecipients(CmsForm $form): array
    {
        return CmsNotify::with('user')
            ->where('form_id', $form->id)
            ->where('active', true)
            ->get()
            ->flatMap(fn (CmsNotify $notify): array => [
                ...CmsFormField::parseEmails($notify->recipients),
                ...($notify->user?->email ? [$notify->user->email] : []),
            ])
            ->all();
    }

    /**
     * The submitted values as label => text, in the form's order.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, string>
     */
    private static function rows(CmsForm $form, array $input): array
    {
        $rows = [];
        foreach ($form->fields as $field) {
            if (! $field->active) {
                continue;
            }
            $value = $input[$field->alias] ?? '';
            $rows[$field->name] = is_array($value) ? implode(', ', $value) : (string) $value;
        }

        return $rows;
    }
}
