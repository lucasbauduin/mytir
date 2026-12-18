<x-mail::message>
# Bonjour {{ $user->first_name }},

Vous avez demandé à utiliser cette adresse pour votre compte MyTir. Pour la valider, utilisez le lien ci-dessous.

<x-mail::button :url="$url">
Valider mon adresse
</x-mail::button>

Ce lien est utilisable une seule fois et valable jusqu'au {{ $expiresAt->timezone(config('app.timezone'))->translatedFormat('d/m/Y à H:i') }}.

Si vous n'êtes pas à l'origine de cette demande, ignorez ce message : aucune modification ne sera effectuée.

@include('emails.signature')
</x-mail::message>
