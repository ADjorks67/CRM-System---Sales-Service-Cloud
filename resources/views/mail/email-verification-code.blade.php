<x-mail::message>
# Verify your email

Hello {{ $notifiable->name }},

Your Relata verification code is:

**{{ $code }}**

Enter this code on the verify-email page. It expires in {{ $expiresMinutes }} minutes.

If you did not create a Relata shop, you can ignore this email.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
