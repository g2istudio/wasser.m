{{-- "This is my brand": opens the request form of the brand portal. A brand with an approved account shows the mark and keeps only a small link. --}}
@if (\App\Support\VerifiedBrands::has($brand->id))
<p class="meta">{!! \App\Support\VerifiedBrands::badge() !!} <a href="/brand-portal/register?brand={{ $brand->slug }}" rel="nofollow" data-de="Sie vertreten diese Marke? Zugang anfragen" data-en="Do you represent this brand? Request access">Sie vertreten diese Marke? Zugang anfragen</a></p>
@else
<div class="brand-claim"><a class="btn" href="/brand-portal/register?brand={{ $brand->slug }}" rel="nofollow" data-de="Das ist meine Marke" data-en="This is my brand">Das ist meine Marke</a> <span class="meta" data-de="Für Hersteller: Profil und Produkte selbst pflegen" data-en="For manufacturers: manage your profile and products">Für Hersteller: Profil und Produkte selbst pflegen</span></div>
@endif
