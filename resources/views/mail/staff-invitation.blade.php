<x-mail::message>
# Join {{ $shopName }}

{{ $invitation->invitedBy?->name ?? 'A teammate' }} invited you to Relata as **{{ $roleName }}**.

<x-mail::button :url="$url">
Accept invitation
</x-mail::button>

This link expires {{ $expiresAt->timezone('Africa/Accra')->format('j M Y, g:ia') }} Accra time. If you did not expect this, you can ignore the email.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
