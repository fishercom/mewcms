<?php

use App\Mail\FormSubmissionMail;
use App\Models\AdmModule;
use App\Models\CmsForm;
use App\Models\CmsFormField;
use App\Models\CmsLang;
use App\Models\CmsRegister;
use App\Models\CmsRegisterField;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Mail::fake();
    $this->admin = User::factory()->superAdmin()->create();
    CmsLang::create(['name' => 'Español', 'iso' => 'es', 'active' => true]);

    $this->form = CmsForm::create(['name' => 'Contacto', 'alias' => 'contacto', 'recipients' => 'info@example.com, boss@example.com', 'active' => true]);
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
            && $mail->hasTo('boss@example.com')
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
    $this->form->update(['recipients' => null]);

    submitContact('Consulta');

    Mail::assertNothingSent();
});

test('the public form config has the option images but never the recipients', function (): void {
    $response = $this->getJson('/api/forms/contacto')->assertOk();

    expect($response->json('fields.0.option_images'))->toBe([null, '/media/empleo.png'])
        ->and($response->getContent())->not->toContain('rrhh@example.com')
        ->and($response->getContent())->not->toContain('info@example.com');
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

test('the admin saves the form default recipients', function (): void {
    $this->actingAs($this->admin)->put(route('forms.update', $this->form->id), [
        'name' => 'Contacto',
        'alias' => 'contacto',
        'recipients' => "ventas@example.com;\nsoporte@example.com",
        'active' => true,
        'fields' => [],
    ])->assertRedirect(route('forms.index'));

    expect($this->form->fresh()->recipients)->toBe('ventas@example.com, soporte@example.com');
});

test('received messages show and filter by subject', function (): void {
    foreach (['Consulta', 'Empleo'] as $subject) {
        $register = CmsRegister::create(['form_id' => $this->form->id, 'name' => $subject, 'email' => 'a@example.com']);
        CmsRegisterField::create(['register_id' => $register->id, 'field_id' => $this->subject->id, 'value' => $subject]);
    }

    $this->actingAs($this->admin)->get(route('registers.index', ['form_id' => $this->form->id, 'subject' => 'Empleo']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('subjects', ['Consulta', 'Empleo'])
            ->has('items.data', 1)
            ->where('items.data.0.name', 'Empleo'));
});

test('the Cuentas de correo addresses move to their form', function (): void {
    $form = CmsForm::create(['name' => 'Otro', 'alias' => 'otro', 'active' => true]);
    $migration = require database_path('migrations/2026_12_14_200000_move_form_recipients_and_remove_notifies.php');
    $migration->down();
    Schema::create('cms_notifies', function ($table): void {
        $table->increments('id');
        $table->integer('form_id');
        $table->bigInteger('user_id')->nullable();
        $table->text('recipients')->nullable();
        $table->boolean('active')->nullable();
        $table->timestamps();
    });
    DB::table('cms_notifies')->insert([
        ['form_id' => $form->id, 'user_id' => $this->admin->id, 'recipients' => 'a@example.com; bad', 'active' => true],
        ['form_id' => $form->id, 'user_id' => null, 'recipients' => 'off@example.com', 'active' => false],
    ]);

    $migration->up();

    expect($form->fresh()->recipients)->toBe('a@example.com, '.$this->admin->email)
        ->and(Schema::hasTable('cms_notifies'))->toBeFalse()
        ->and(AdmModule::where('route', 'notifies.index')->exists())->toBeFalse();
});
