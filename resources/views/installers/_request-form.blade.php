{{-- $installer (optional), $product (optional) --}}
<section class="wm-panel installer-request" id="anfrage">
@if (session('installer_ok'))
<div class="form-success" role="status" data-de="Danke! Ihre Anfrage ist bei uns eingegangen. Der Fachbetrieb bzw. unser Team meldet sich per E-Mail bei Ihnen." data-en="Thank you! We received your request. The installer or our team will reply by email.">Danke! Ihre Anfrage ist bei uns eingegangen. Der Fachbetrieb bzw. unser Team meldet sich per E-Mail bei Ihnen.</div>
@endif
<h2>@if (! empty($installer))<span data-de="Anfrage an" data-en="Request to">Anfrage an</span> {{ $installer->name }}@else<span data-de="Fachbetrieb in Ihrer Nähe anfragen" data-en="Request an installer near you">Fachbetrieb in Ihrer Nähe anfragen</span>@endif</h2>
@if (! empty($installer) && $installer->sample)
<p class="meta" data-de="Dies ist ein Musterprofil. Ihre Anfrage geht an das WASSER.MARKET-Team, das Ihnen einen passenden Betrieb vermittelt." data-en="This is a sample profile. Your request goes to the WASSER.MARKET team, who will refer a suitable installer.">Dies ist ein Musterprofil. Ihre Anfrage geht an das WASSER.MARKET-Team, das Ihnen einen passenden Betrieb vermittelt.</p>
@else
<p class="meta" data-de="Kostenlos und unverbindlich. Wir geben Ihre Daten nur an den gewählten Fachbetrieb weiter." data-en="Free and non-binding. We only pass your details to the chosen installer.">Kostenlos und unverbindlich. Wir geben Ihre Daten nur an den gewählten Fachbetrieb weiter.</p>
@endif
@if ($errors->any())
<div class="form-error" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
@endif
<form method="post" action="/professionals/anfrage#anfrage" class="installer-form">
@csrf
<input type="hidden" name="installer" value="{{ $installer->slug ?? '' }}">
<input type="hidden" name="product" value="{{ $product->slug ?? request('product') }}">
<input type="text" name="website" class="hp" tabindex="-1" autocomplete="off" aria-hidden="true">
<label><span data-de="Name" data-en="Name">Name</span><input name="name" required maxlength="120" value="{{ old('name') }}" autocomplete="name"></label>
<label><span data-de="E-Mail" data-en="Email">E-Mail</span><input type="email" name="email" required maxlength="191" value="{{ old('email') }}" autocomplete="email"></label>
<label><span data-de="Telefon (optional)" data-en="Phone (optional)">Telefon (optional)</span><input name="phone" maxlength="40" value="{{ old('phone') }}" autocomplete="tel"></label>
<label><span data-de="PLZ" data-en="Postcode">PLZ</span><input name="plz" required pattern="\d{5}" inputmode="numeric" maxlength="5" value="{{ old('plz', request('q') && preg_match('/^\d{5}$/', request('q')) ? request('q') : '') }}" autocomplete="postal-code"></label>
<label><span data-de="Anliegen" data-en="What do you need?">Anliegen</span><select name="need">@foreach (\App\Http\Controllers\InstallerController::NEEDS as $de => $en)<option value="{{ $de }}" data-de="{{ $de }}" data-en="{{ $en }}" @selected(old('need') === $de)>{{ $de }}</option>@endforeach</select></label>
<label class="wide"><span data-de="Nachricht (optional)" data-en="Message (optional)">Nachricht (optional)</span><textarea name="message" rows="4" maxlength="2000">{{ old('message') }}</textarea></label>
<label class="wide check"><input type="checkbox" name="consent" value="1" required> <span data-de="Ich bin einverstanden, dass meine Angaben zur Bearbeitung der Anfrage gespeichert und weitergegeben werden." data-en="I agree that my details are stored and passed on to handle this request.">Ich bin einverstanden, dass meine Angaben zur Bearbeitung der Anfrage gespeichert und weitergegeben werden.</span></label>
<button class="btn primary" type="submit" data-de="Anfrage senden" data-en="Send request">Anfrage senden</button>
</form>
</section>
