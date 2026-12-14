<x-mail::message>
# {{ __('Nuevo mensaje: :form', ['form' => $form->name]) }}

@foreach ($rows as $label => $value)
**{{ $label }}**<br>
{!! nl2br(e($value)) !!}

@endforeach
</x-mail::message>
