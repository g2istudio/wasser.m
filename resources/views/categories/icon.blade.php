{{-- Line icons of the category cards. Dark lines: the device, .w: water. One drawing per key in resources/data/category-pages.php. --}}
<svg viewBox="0 0 48 48" width="40" height="40" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
@switch($key)
@case('umkehrosmoseanlagen')
{{-- three cartridges on one manifold --}}
<path d="M4 10h40"/><path d="M9 10v4M24 10v4M39 10v4"/><rect x="4" y="14" width="10" height="25" rx="4"/><rect x="19" y="14" width="10" height="25" rx="4"/><rect x="34" y="14" width="10" height="25" rx="4"/><path class="w" d="M4 25h10v10a4 4 0 0 1-4 4H8a4 4 0 0 1-4-4zM19 25h10v10a4 4 0 0 1-4 4h-2a4 4 0 0 1-4-4zM34 25h10v10a4 4 0 0 1-4 4h-2a4 4 0 0 1-4-4z"/>
@break
@case('untertisch-umkehrosmose')
{{-- tap and worktop, cartridges in the cupboard below --}}
<path d="M3 20h42M7 20v23h34V20"/><path d="M21 20V9a5 5 0 0 1 10 0v2"/><path class="w" d="M31 14.500v2"/><path d="M13 26h22"/><rect class="w" x="14" y="26" width="8" height="12" rx="3"/><rect class="w" x="26" y="26" width="8" height="12" rx="3"/>
@break
@case('tanklose-umkehrosmose')
{{-- slim unit, the storage tank is crossed out --}}
<rect x="4" y="8" width="17" height="33" rx="3"/><path d="M9 14h7"/><path class="w" d="M12.5 21c2.6 3.2 4 5.3 4 7.200a4 4 0 0 1-8 0c0-1.9 1.4-4 4-7.200z"/><path d="M35 16v-4M32 12h6"/><rect x="27" y="16" width="16" height="22" rx="7"/><path d="M31 38v3M39 38v3"/><path class="x" d="M25 41 45 12"/>
@break
@case('auftisch-umkehrosmose')
{{-- unit standing on the worktop, glass under the spout --}}
<path d="M3 41h42"/><path d="M10 41V11a4 4 0 0 1 4-4h20a4 4 0 0 1 4 4v7H22v23"/><path d="M27 12h6M31 18v3"/><path class="w" d="M26.8 32h8.400l-.9 9h-6.600z"/><path d="M26 26h10l-1.7 15h-6.600z"/>
@break
@case('trinkwasserfilter')
{{-- one cartridge feeding a glass --}}
<path d="M3 11h31a4 4 0 0 1 4 4v3"/><path d="M8 11h14v5H8z"/><path class="w" d="M9 26h12v10a5 5 0 0 1-5 5h-2a5 5 0 0 1-5-5z"/><path d="M9 16h12v20a5 5 0 0 1-5 5h-2a5 5 0 0 1-5-5z"/><path class="w" d="M31.9 32h12.200l-1 9H32.900z"/><path d="M31 25h14l-1.9 16H32.900z"/>
@break
@case('kannenfilter')
{{-- jug with handle and filter insert --}}
<path class="w" d="M9.7 30h22.600l-1 8a3 3 0 0 1-3 3H13.700a3 3 0 0 1-3-3z"/><path d="M5 9h30l-3.7 29a3 3 0 0 1-3 3H13.700a3 3 0 0 1-3-3L8 15z"/><path d="M34 14h5a4 4 0 0 1 4 4v9a5 5 0 0 1-5 5h-5.7"/><path d="M8 15h26M16 15v7a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2v-7"/>
@break
@case('duschfilter')
{{-- shower head on its pipe, cartridge in the pipe --}}
<path d="M8 44V13a8 8 0 0 1 8-8h5a8 8 0 0 1 8 8v2"/><rect class="w" x="3" y="22" width="10" height="14" rx="3"/><path d="M18 26a11 11 0 0 1 22 0z"/><path class="w" d="M21 31v3M29 31v3M37 31v3M25 38v3M33 38v3"/>
@break
@case('hauswasserfilter')
{{-- house with a drop --}}
<path d="M4 23 24 6l20 17"/><path d="M9 19v23h30V19"/><path class="w" d="M24 18c4.6 5.6 7 9.3 7 12.500a7 7 0 0 1-14 0c0-3.2 2.4-6.9 7-12.500z"/>
@break
@case('wasserenthaerter')
{{-- drop with Ca, less of it --}}
<path class="w" d="M19 5c9 10.5 14 17.8 14 24a14 14 0 0 1-28 0C5 22.8 10 15.5 19 5z"/><path d="M17.5 25.500a4.5 4.5 0 1 0 0 7"/><circle cx="24" cy="30.5" r="2.8"/><path d="M26.8 27.500v6"/><path d="M41 14v22M36 31l5 5 5-5"/>
@break
@case('wasserspender')
{{-- cooler with a bottle on top --}}
<path class="w" d="M16 11h16v5l-4 3h-8l-4-3z"/><path d="M16 14V7a3 3 0 0 1 3-3h10a3 3 0 0 1 3 3v7c0 2.5-4 2.5-4 5h-8c0-2.5-4-2.5-4-5z"/><rect x="12" y="19" width="24" height="25" rx="3"/><path d="M12 36h24"/><path class="h" d="M19 24v4"/><path class="w" d="M29 24v4"/>
@break
@case('uv-systeme')
{{-- lamp with rays --}}
<rect class="w" x="9" y="7" width="30" height="9" rx="4.5"/><path d="M4 11.500h5M39 11.500h5"/><path class="w" d="M14 21v3M24 21v3M34 21v3"/><path d="M11 30v7a5 5 0 0 0 10 0v-7M27 30l5 12 5-12"/>
@break
@case('wasserstoffflaschen')
{{-- portable bottle with H2 and bubbles --}}
<path class="w" d="M13 20h22v19a4 4 0 0 1-4 4H17a4 4 0 0 1-4-4z"/><path d="M18 4h12v6H18z"/><path d="M18 10c0 3-5 3-5 7v22a4 4 0 0 0 4 4h14a4 4 0 0 0 4-4V17c0-4-5-4-5-7"/><path d="M17.5 25v10M24 25v10M17.5 30H24"/><path d="M27.5 33.300a2 2 0 0 1 3.7 1c0 1.4-3.7 2.5-3.7 4.200h4" stroke-width="1.7"/>
@break
@case('wasserionisierer')
{{-- two electrodes in water --}}
<path class="w" d="M6 25h36v14a4 4 0 0 1-4 4H10a4 4 0 0 1-4-4z"/><path d="M6 19v20a4 4 0 0 0 4 4h28a4 4 0 0 0 4-4V19"/><path d="M16 16v20M32 16v20" stroke-width="3.5"/><path d="M12.5 8h7M28.5 8h7M32 4.500v7"/>
@break
@case('kuechen-wassersysteme')
{{-- kitchen tap with chilled and hot water --}}
<path d="M4 41h40"/><path d="M13 41V15a10 10 0 0 1 20 0v3"/><path d="M29 18h8"/><path d="M9 41h8M13 29h6"/><path class="w" d="M33 23v2M33 29v2M33 35v2"/><path class="h" d="M22 25v4"/><path class="w" d="M22 33v3"/>
@break
@case('gewerbe-industrie')
{{-- factory with a drop --}}
<path d="M5 42V20l11 7v-7l11 7V8h9l2 34z"/><path d="M2 42h44"/><path class="w" d="M21 29.500c2.800 3.300 4 5.200 4 7a4 4 0 0 1-8 0c0-1.800 1.200-3.700 4-7z"/>
@break
@case('membranen-komponenten')
{{-- wound membrane element --}}
<path class="w" d="M12 14h26v20H12z" stroke="none"/><path d="M12 14h26M12 34h26"/><ellipse cx="12" cy="24" rx="6" ry="10"/><path d="M38 14c3.300 0 6 4.500 6 10s-2.700 10-6 10"/><ellipse cx="12" cy="24" rx="2" ry="3.500"/><path class="w" d="M22 14c3 3 4 6 4 10s-1 7-4 10M30 14c3 3 4 6 4 10s-1 7-4 10" fill="none"/>
@break
@default
<path class="w" d="M24 6c8.5 10 13 16.8 13 22.500a13 13 0 0 1-26 0C11 22.8 15.5 16 24 6z"/>
@endswitch
</svg>
