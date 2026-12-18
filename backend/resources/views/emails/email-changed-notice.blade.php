<x-mail::message>
# Bonjour {{ $user->first_name }},

L'adresse e-mail de votre compte MyTir a été remplacée par {{ $newEmail }}. Cette adresse n'est plus associée au compte.

Si vous n'êtes pas à l'origine de ce changement, contactez le club.

@include('emails.signature')
</x-mail::message>
