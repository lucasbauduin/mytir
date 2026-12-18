<x-mail::message>
# Bonjour {{ $user->first_name }},

Une réinitialisation du mot de passe de votre compte MyTir a été demandée.

<x-mail::button :url="$url">
Choisir un nouveau mot de passe
</x-mail::button>

Ce lien est utilisable une seule fois et expire dans {{ $minutes }} minutes.

Si vous n'êtes pas à l'origine de cette demande, ignorez ce message : votre mot de passe reste inchangé.

@include('emails.signature')
</x-mail::message>
