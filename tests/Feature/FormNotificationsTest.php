<?php

use App\Mail\FormSubmissionMail;
use App\Models\CmsForm;
use App\Models\CmsFormField;
use App\Models\CmsLang;
use App\Models\CmsNotify;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Mail::fake();
    $this->admin = User::factory()->superAdmin()->create();
    CmsLang::create(['name' => 'Español', 'iso' => 'es', 'active' => true]);

    $this->form = CmsForm::create(['name' => 'Contacto', 'alias' => 'contacto', 'active' => true]);
    $this->subject = CmsFormField::create([
        'form_id' => $this->form->id,
        'name' => 'Asunto',
        'alias' => 'asunto',
        'type' => 'radio',
        'options' => ['Consulta', 'Empleo'],
        'option_settings' => [null, ['image' => '/media/empleo.png', 'recipients' => 'rrhh@example.com; jobs@example.com']],
        'active' => true,
    ]);
    CmsFormField::create(['form_id' => $this->form->id, 'name' => 'Correo', 'alias' => 'correo', 'type' => 'email', 'active' => true]);
    CmsNotify::create(['form_id' => $this->form->id, 'user_id' => $this->admin->id, 'recipients' => 'info@example.com', 'active' => true]);
});

function submitContact(string $subject): void
{
    test()->postJson('/api/forms/submit', [
        'form_alias' => 'contacto',
        'asunto' => $subject,
        'correo' => 'visitor@example.com',
    ])->assertOk()->assertJson(['success' => true]);
}

test('a submission goes to the default recipients when its option has none', function (): void {
    submitContact('Consulta');

    Mail::assertSent(FormSubmissionMail::class, function (FormSubmissionMail $mail): bool {
        return $mail->hasTo('info@example.com')
            && $mail->hasTo($this->admin->email)
            && ! $mail->hasTo('rrhh@example.com')
            && $mail->hasReplyTo('visitor@example.com')
            && $mail->rows['Asunto'] === 'Consulta';
    });
});

test('an option with its own recipients replaces the default ones', function (): void {
    submitContact('Empleo');

    Mail::assertSent(FormSubmissionMail::class, function (FormSubmissionMail $mail): bool {
        return $mail->hasTo('rrhh@example.com')
            && $mail->hasTo('jobs@example.com')
            && ! $mail->hasTo('info@example.com');
    });
});

test('nothing is mailed without recipients', function (): void {
    CmsNotify::query()->update(['active' => false]);

    submitContact('Consulta');

    Mail::assertNothingSent();
});

test('the public form config has the option images but never the recipients', function (): void {
    $response = $this->getJson('/api/forms/contacto')->assertOk();

    expect($response->json('fields.0.option_images'))->toBe([null, '/media/empleo.png'])
        ->and($response->getContent())->not->toContain('rrhh@example.com');
});

test('the admin saves option settings in step with the options', function (): void {
    $this->actingAs($this->admin)->put(route('forms.update', $this->form->id), [
        'name' => 'Contacto',
        'alias' => 'contacto',
        'active' => true,
        'fields' => [[
            'id' => $this->subject->id,
            'name' => 'Asunto',
            'alias' => 'asunto',
            'type' => 'radio',
            'options' => ['Consulta', 'Reclamo'],
            'option_settings' => [['image' => '', 'recipients' => 'a@example.com, b@example.com'], null, ['recipients' => 'stale@example.com']],
            'active' => true,
        ]],
    ])->assertRedirect(route('forms.index'));

    expect($this->subject->fresh()->option_settings)->toBe([['image' => null, 'recipients' => 'a@example.com, b@example.com'], null]);
});

test('the admin rejects invalid option recipients', function (): void {
    $this->actingAs($this->admin)->put(route('forms.update', $this->form->id), [
        'name' => 'Contacto',
        'alias' => 'contacto',
        'active' => true,
        'fields' => [[
            'id' => $this->subject->id,
            'name' => 'Asunto',
            'alias' => 'asunto',
            'type' => 'radio',
            'options' => ['Consulta'],
            'option_settings' => [['recipients' => 'not-an-email']],
            'active' => true,
        ]],
    ])->assertSessionHasErrors('fields.0.option_settings.0.recipients');
});
