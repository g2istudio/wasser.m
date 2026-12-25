<x-filament-panels::page>
    @if ($disputes !== '')
        <x-filament::section icon="heroicon-o-exclamation-triangle" icon-color="warning">
            <x-slot name="heading">{{ __('Another person has requested access to :brand', ['brand' => $disputes]) }}</x-slot>
            {{ __('We are checking the request. Your access stays as it is until then. If you do not know about it, write to :contact.', ['contact' => config('wasser.company.email')]) }}
        </x-filament::section>
    @endif
    @if ($active)
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:1rem">
            @foreach ($stats as [$label, $count, $path])
                <x-filament::section>
                    <a href="{{ url('/brand-portal/'.$path) }}" style="display:block">
                        <div style="font-size:1.75rem;font-weight:700">{{ $count }}</div>
                        <div style="font-size:.875rem;opacity:.75">{{ $label }}</div>
                    </a>
                </x-filament::section>
            @endforeach
        </div>
    @else
        <x-filament::section>
            <x-slot name="heading">{{ __('We are checking your request') }}</x-slot>
            {{ __('We make sure that only the manufacturer can manage a brand. As soon as your request is approved, your products and reviews appear here.') }}
        </x-filament::section>
    @endif

    <x-filament::section>
        <x-slot name="heading">{{ __('Your brands') }}</x-slot>
        @foreach ($members as $m)
            <div style="display:flex;justify-content:space-between;gap:1rem;align-items:center;padding:.5rem 0">
                <span>{{ $m->brand?->name ?? $m->brand_name }}</span>
                <x-filament::badge :color="['approved' => 'success', 'rejected' => 'danger'][$m->status] ?? 'warning'">
                    {{ ['approved' => __('Active'), 'rejected' => __('Declined')][$m->status] ?? __('Being checked') }}
                </x-filament::badge>
            </div>
        @endforeach
    </x-filament::section>
</x-filament-panels::page>
