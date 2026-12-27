Neue {{ $kind }} wartet auf Freigabe.

Frage: {!! $question->title !!}

{!! $body !!}

Prüfen und veröffentlichen: {{ url('/admin/community-questions/'.$question->id.'/edit') }}
