<x-mail::message>
# Bonjour {{ $user->first_name }},

Une nouvelle actualité vient d'être publiée : **{{ $news->title }}**.

<x-mail::button :url="$url">
Lire l'actualité
</x-mail::button>

@include('emails.signature')
</x-mail::message>
