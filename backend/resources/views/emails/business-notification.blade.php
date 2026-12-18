<x-mail::message>
# Bonjour {{ $user->first_name }},

{{ $body }}

<x-mail::button :url="$url">
{{ $buttonLabel }}
</x-mail::button>

@include('emails.signature')
</x-mail::message>
