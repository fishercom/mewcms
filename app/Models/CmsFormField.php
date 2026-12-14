<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CmsFormField extends Model
{
    protected $table = 'cms_form_fields';

    protected $fillable = [
        'form_id',
        'name',
        'alias',
        'type',
        'options',
        'option_settings',
        'active',
    ];

    /** The per-option recipients must never reach the public form config */
    protected $hidden = ['option_settings'];

    protected $casts = [
        'options' => 'array',
        'option_settings' => 'array',
        'active' => 'boolean',
    ];

    public function form()
    {
        return $this->belongsTo(CmsForm::class, 'form_id');
    }

    /**
     * The settings of one option (by its position in `options`).
     *
     * @return array{image?: string|null, recipients?: string|null}
     */
    public function optionSettings(int $index): array
    {
        $settings = $this->option_settings[$index] ?? null;

        return is_array($settings) ? $settings : [];
    }

    /**
     * The image of each option, in order (null where there is none), for the public form.
     *
     * @return array<int, string|null>
     */
    public function optionImages(): array
    {
        return collect($this->options ?? [])
            ->keys()
            ->map(fn (int $index): ?string => ($this->optionSettings($index)['image'] ?? null) ?: null)
            ->all();
    }

    /**
     * Keep the settings in step with the options: one entry per option, empty ones as null, and
     * no column value at all when no option has anything set.
     *
     * @param  array<int, mixed>|null  $options
     * @param  array<int, mixed>|null  $settings
     * @return array<int, array{image: string|null, recipients: string|null}|null>|null
     */
    public static function normalizeOptionSettings(?array $options, ?array $settings): ?array
    {
        if (empty($options) || empty($settings)) {
            return null;
        }

        $normalized = [];
        foreach (array_values($options) as $index => $option) {
            $entry = is_array($settings[$index] ?? null) ? $settings[$index] : [];
            $image = trim((string) ($entry['image'] ?? ''));
            $recipients = implode(', ', self::parseEmails((string) ($entry['recipients'] ?? '')));
            $normalized[] = $image === '' && $recipients === '' ? null : [
                'image' => $image === '' ? null : $image,
                'recipients' => $recipients === '' ? null : $recipients,
            ];
        }

        return array_filter($normalized) === [] ? null : $normalized;
    }

    /**
     * The addresses of a list separated by commas, semicolons, spaces or new lines.
     *
     * @return array<int, string>
     */
    public static function parseEmails(?string $list): array
    {
        return collect(preg_split('/[\s,;]+/', (string) $list) ?: [])
            ->map(fn (string $email): string => trim($email))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}
