<x-mail::message>
# Bonjour {{ $user->first_name }},

Vous êtes invité(e) à rejoindre MyTir. Pour activer votre compte et choisir votre mot de passe, utilisez le lien ci-dessous.

<x-mail::button :url="$url">
Activer mon compte
</x-mail::button>

Ce lien est personnel, utilisable une seule fois et valable jusqu'au {{ $expiresAt->timezone(config('app.timezone'))->translatedFormat('d/m/Y à H:i') }}.

Si vous n'attendiez pas cette invitation, ignorez simplement ce message.

@include('emails.signature')
</x-mail::message>
