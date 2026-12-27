{{-- $topicCounts, $topic (the current one is left out) --}}
@php($isEn = app()->getLocale() === 'en')
<div class="community-topics">
@foreach (\App\Support\CommunityTopics::all() as $key => $t)
@if (isset($topicCounts[$key]) && $key !== $topic)
@php($text = \App\Support\CommunityTopics::text($key))
@php(['count' => $count, 'critical' => $critical] = $topicCounts[$key])
<a href="/community/{{ $key }}"><i aria-hidden="true">{{ $t['icon'] }}</i><b>{{ $text['name'] }}</b><span>{{ $text['short'] }}</span><small>{{ $count }} {{ $isEn ? ($count === 1 ? 'experience' : 'experiences') : ($count === 1 ? 'Erfahrung' : 'Erfahrungen') }}@if ($critical), {{ $critical }} {{ $isEn ? 'critical' : 'kritisch' }}@endif</small></a>
@endif
@endforeach
</div>
