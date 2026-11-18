<x-mail::message>
# Your Relata account is ready

Hi {{ $notifiable->name }},

An administrator created a Relata account for you.

**Email:** {{ $notifiable->email }}  
**Temporary password:** {{ $temporaryPassword }}

Sign in at [{{ $loginUrl }}]({{ $loginUrl }}) with that password, or set a new password with the button below.

<x-mail::button :url="$url">
Set your password
</x-mail::button>

This link expires in {{ config('auth.passwords.'.config('auth.defaults.passwords').'.expire') }} minutes. If you did not expect this, you can ignore the email.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
