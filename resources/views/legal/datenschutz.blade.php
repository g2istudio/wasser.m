@php($c = config('wasser.company'))
@php($isEn = app()->getLocale() === 'en')
@extends('layouts.site', ['locale' => app()->getLocale(), 'title' => 'Datenschutzerklärung | WASSER.MARKET', 'description' => 'Welche Daten WASSER.MARKET verarbeitet, wofür, wie lange, und welche Rechte Sie haben. Google Analytics lädt nur mit Ihrer Einwilligung.'])

@push('head')
<link rel="canonical" href="{{ config('wasser.site_url') }}/datenschutz">
<meta name="robots" content="index,follow">
<meta name="wm-description-en" content="Which data WASSER.MARKET processes, why, for how long, and which rights you have. Google Analytics only loads with your consent.">
@endpush

@section('main')
<main>
<div class="container legal-page">
<div class="breadcrumbs"><a href="/">{{ $isEn ? 'Home' : 'Startseite' }}</a> / {{ $isEn ? 'Privacy' : 'Datenschutz' }}</div>
<h1>{{ $isEn ? 'Privacy policy' : 'Datenschutzerklärung' }}</h1>
@if ($isEn)
<h2>1. Controller</h2>
@include('legal._address')
@if ($c['eu_representative'])
<p>Representative in the EU under Art. 27 GDPR: {{ $c['eu_representative'] }}</p>
@endif
<h2>2. Visiting the website and hosting</h2>
<p>The website runs on a server in Germany. When you open a page, the server processes technically necessary data: IP address, time, requested address, browser identification and, where sent, the page visited before. This is needed to deliver the page and to detect attacks. The legal basis is our legitimate interest in secure operation (Art. 6(1)(f) GDPR).</p>
<h2>3. Necessary cookies and local storage</h2>
<p>We set a session cookie and a security cookie (XSRF-TOKEN). For the session we store the IP address and browser identification as long as it exists. The local storage of your browser holds your language, your comparison list, your “helpful” votes and your cookie decision. This storage is strictly necessary for the functions you use (Section 25(2) no. 2 TDDDG).</p>
<h2>4. Google Analytics, only with your consent</h2>
<p>If you agree in the cookie notice, we load Google Analytics 4 by Google Ireland Limited, Gordon House, Barrow Street, Dublin 4, Ireland. Google then processes, among other things, visited pages, approximate location, device and browser data and sets cookies whose names start with <code>_ga</code>. This shows us which pages are used. Data may also be processed in the USA. Google LLC is certified under the EU-US Data Privacy Framework.</p><p>The legal basis is your consent (Art. 6(1)(a) GDPR, Section 25(1) TDDDG). Without it, Google Analytics is not loaded. You can change your decision for the future at any time: <a class="link" href="#" data-consent-open>open cookie settings</a>. More in <a class="link" href="https://policies.google.com/privacy?hl=en" rel="noopener" target="_blank">Google’s privacy policy</a>.</p>
<h2>5. Pictures from manufacturers and shops</h2>
<p>Some product pictures are loaded directly from the servers of manufacturers and shops. They receive your IP address and technical browser data. We embed the pictures to show the devices clearly (Art. 6(1)(f) GDPR). Some of these servers are outside the EU.</p>
<h2>6. Price alert</h2>
<p>For a price alert we store your e-mail address, the product and your target price. The alert only starts after you open the link in the confirmation e-mail. The legal basis is your consent (Art. 6(1)(a) GDPR). Every message contains a link to unsubscribe.</p>
<h2>7. Comparison by link</h2>
<p>When you paste a link to another shop on the comparison page, our server opens that page. The text of the product page is read by an AI service of the provider Anthropic (USA) to recognise technical data. This service does not receive your IP address. We store the link, the result and your IP address as a hash to limit the number of requests (Art. 6(1)(b) and (f) GDPR). Please do not paste links or texts with personal details.</p>
<h2>8. Reviews, questions and answers</h2>
<p>When you write a review, we store the name you give, the text, ratings and photos and publish them after a check. You may use a made-up name. To prevent abuse, we store your IP address only as a hash. The legal bases are your consent to publication and our legitimate interest in preventing abuse (Art. 6(1)(a) and (f) GDPR). We delete your review on request. The same applies to questions and answers in the community: name (optional), text and, if chosen, the device.</p>
<p>We also show reviews that were published on other sites and mark them as such, without naming the site: in the original wording or our translation with permission, otherwise as a summary in our own words. We do not publish the author's name. Photos appear only with the author's permission; until then we keep the author's name as shown there and the photos internally so that we can ask. The legal basis is our legitimate interest in informing visitors about experiences with the devices (Art. 6(1)(f) GDPR). You can object at any time.</p>
<h2>9. Requests to installers</h2>
<p>When you send a request to an installer, we process the details from the form and pass them to the business you chose so that it can answer. Businesses that register give us company and contact data for publication. The legal basis is Art. 6(1)(b) GDPR. Here too, we store the IP address only as a hash.</p>
<h2>10. Brand account and contact with manufacturers</h2>
<p>For a brand account we store name, e-mail address, a hashed password and the brand it belongs to (Art. 6(1)(b) GDPR). To check product data, we also store business contact details that manufacturers publish on their websites and write to them (Art. 6(1)(f) GDPR). Manufacturers can object at any time.</p>
<h2>11. E-mail to us</h2>
<p>If you write to us, we process your message and your address in order to answer (Art. 6(1)(b) or (f) GDPR).</p>
<h2>12. Access from a third country</h2>
<p>The provider is based in the Philippines. The EU Commission has not issued an adequacy decision for this country. The data is stored on the server in Germany; it may be accessed from the Philippines to administer the website.</p>
<h2>13. How long we keep data</h2>
<p>We keep personal data only as long as it is needed for the stated purpose or required by law. We keep price alerts until you unsubscribe, reviews until you ask us to delete them and brand accounts until they are closed.</p>
<h2>14. Your rights</h2>
<p>You have the right to access, rectification, erasure, restriction of processing and data portability (Art. 15 to 20 GDPR). <strong>You can object to processing based on legitimate interests (Art. 21 GDPR).</strong> You can withdraw consent for the future at any time. Write to <a class="link" href="mailto:{{ $c['email'] }}">{{ $c['email'] }}</a>. You can also complain to a data protection authority, for example where you live.</p><p>There is no automated decision-making with legal effect for you.</p>
<p class="meta">Last updated: December 2026</p>
@else
<h2>1. Verantwortlicher</h2>
@include('legal._address')
@if ($c['eu_representative'])
<p>Vertreter in der EU nach Art. 27 DSGVO: {{ $c['eu_representative'] }}</p>
@endif
<h2>2. Aufruf der Website und Hosting</h2>
<p>Die Website läuft auf einem Server in Deutschland. Beim Aufruf verarbeitet der Server technisch notwendige Daten: IP-Adresse, Zeitpunkt, aufgerufene Adresse, Browserkennung und gegebenenfalls die zuvor besuchte Seite. Das ist nötig, um die Seite auszuliefern und Angriffe zu erkennen. Rechtsgrundlage ist unser berechtigtes Interesse an einem sicheren Betrieb (Art. 6 Abs. 1 lit. f DSGVO).</p>
<h2>3. Notwendige Cookies und lokaler Speicher</h2>
<p>Wir setzen ein Sitzungs-Cookie und ein Sicherheits-Cookie (XSRF-TOKEN). Zur Sitzung speichern wir IP-Adresse und Browserkennung, solange sie besteht. Im lokalen Speicher Ihres Browsers liegen Ihre Sprache, Ihre Vergleichsliste, Ihre „Hilfreich“-Stimmen und Ihre Cookie-Entscheidung. Diese Speicherung ist für die gewünschten Funktionen unbedingt erforderlich (§ 25 Abs. 2 Nr. 2 TDDDG).</p>
<h2>4. Google Analytics, nur mit Ihrer Einwilligung</h2>
<p>Wenn Sie im Cookie-Hinweis zustimmen, laden wir Google Analytics 4 der Google Ireland Limited, Gordon House, Barrow Street, Dublin 4, Irland. Google verarbeitet dann unter anderem aufgerufene Seiten, ungefähren Standort, Geräte- und Browserdaten und setzt Cookies, deren Namen mit <code>_ga</code> beginnen. Wir sehen damit, welche Seiten genutzt werden. Daten können auch in den USA verarbeitet werden. Google LLC ist nach dem EU-US Data Privacy Framework zertifiziert.</p><p>Rechtsgrundlage ist Ihre Einwilligung (Art. 6 Abs. 1 lit. a DSGVO, § 25 Abs. 1 TDDDG). Ohne Zustimmung wird Google Analytics nicht geladen. Sie können Ihre Entscheidung jederzeit für die Zukunft ändern: <a class="link" href="#" data-consent-open>Cookie-Einstellungen öffnen</a>. Mehr dazu in der <a class="link" href="https://policies.google.com/privacy?hl=de" rel="noopener" target="_blank">Datenschutzerklärung von Google</a>.</p>
<h2>5. Bilder von Herstellern und Shops</h2>
<p>Ein Teil der Produktbilder wird direkt von den Servern der Hersteller und Shops geladen. Dabei erhalten diese Ihre IP-Adresse und technische Browserdaten. Wir binden die Bilder ein, um die Geräte erkennbar zu zeigen (Art. 6 Abs. 1 lit. f DSGVO). Einzelne Server stehen außerhalb der EU.</p>
<h2>6. Preisalarm</h2>
<p>Für einen Preisalarm speichern wir Ihre E-Mail-Adresse, das Produkt und Ihren Wunschpreis. Der Alarm wird erst aktiv, wenn Sie den Link in der Bestätigungsmail öffnen. Rechtsgrundlage ist Ihre Einwilligung (Art. 6 Abs. 1 lit. a DSGVO). In jeder Nachricht steht ein Link zum Abmelden.</p>
<h2>7. Vergleich per Link</h2>
<p>Wenn Sie auf der Vergleichsseite einen Link zu einem anderen Shop einfügen, ruft unser Server diese Seite ab. Der Text der Produktseite wird von einem KI-Dienst des Anbieters Anthropic (USA) ausgelesen, um technische Daten zu erkennen. Ihre IP-Adresse erhält dieser Dienst nicht. Wir speichern den Link, das Ergebnis und Ihre IP-Adresse als Prüfwert, um die Zahl der Abfragen zu begrenzen (Art. 6 Abs. 1 lit. b und f DSGVO). Bitte fügen Sie keine Links oder Texte mit persönlichen Angaben ein.</p>
<h2>8. Bewertungen, Fragen und Antworten</h2>
<p>Wenn Sie eine Bewertung schreiben, speichern wir den angegebenen Namen, Text, Noten und Fotos und veröffentlichen sie nach einer Prüfung. Sie können einen Fantasienamen verwenden. Zum Schutz vor Missbrauch speichern wir Ihre IP-Adresse nur als Prüfwert (Hash). Rechtsgrundlagen sind Ihre Einwilligung in die Veröffentlichung und unser berechtigtes Interesse am Schutz vor Missbrauch (Art. 6 Abs. 1 lit. a und f DSGVO). Auf Wunsch löschen wir Ihre Bewertung. Das Gleiche gilt für Fragen und Antworten in der Community: Name (freiwillig), Text und, falls gewählt, das Gerät.</p>
<p>Wir zeigen außerdem Bewertungen, die auf anderen Seiten veröffentlicht wurden, und kennzeichnen sie so, ohne die Seite zu nennen: mit Erlaubnis im Originaltext oder in unserer Übersetzung, sonst als Zusammenfassung in eigenen Worten. Den Namen der Verfasser veröffentlichen wir nicht. Fotos zeigen wir nur mit Erlaubnis der Verfasser; bis dahin speichern wir den dort genannten Namen und die Fotos nur intern, um danach fragen zu können. Rechtsgrundlage ist unser berechtigtes Interesse, über Erfahrungen mit den Geräten zu informieren (Art. 6 Abs. 1 lit. f DSGVO). Sie können jederzeit widersprechen.</p>
<h2>9. Anfragen an Fachbetriebe</h2>
<p>Bei einer Anfrage an einen Fachbetrieb verarbeiten wir die Angaben aus dem Formular und leiten sie an den gewählten Betrieb weiter, damit er antworten kann. Fachbetriebe, die sich eintragen, geben uns Firmen- und Kontaktdaten zur Veröffentlichung. Rechtsgrundlage ist Art. 6 Abs. 1 lit. b DSGVO. Auch hier speichern wir die IP-Adresse nur als Prüfwert.</p>
<h2>10. Markenkonto und Kontakt mit Herstellern</h2>
<p>Für ein Markenkonto speichern wir Name, Funktion im Unternehmen, Telefonnummer, E-Mail-Adresse, verschlüsselt abgelegtes Passwort und die zugeordnete Marke (Art. 6 Abs. 1 lit. b DSGVO). Um Produktdaten zu prüfen, speichern wir außerdem geschäftliche Kontaktdaten, die Hersteller auf ihren Websites veröffentlichen, und schreiben ihnen (Art. 6 Abs. 1 lit. f DSGVO). Dem können Hersteller jederzeit widersprechen.</p>
<h2>11. E-Mail an uns</h2>
<p>Wenn Sie uns schreiben, verarbeiten wir Ihre Nachricht und Ihre Adresse, um zu antworten (Art. 6 Abs. 1 lit. b oder f DSGVO).</p>
<h2>12. Zugriff aus einem Drittland</h2>
<p>Der Anbieter sitzt auf den Philippinen. Für dieses Land gibt es keinen Angemessenheitsbeschluss der EU-Kommission. Die Daten liegen auf dem Server in Deutschland; ein Zugriff zur Verwaltung der Website kann von den Philippinen aus erfolgen.</p>
<h2>13. Speicherdauer</h2>
<p>Wir speichern personenbezogene Daten nur so lange, wie sie für den genannten Zweck nötig sind oder ein Gesetz es verlangt. Preisalarme speichern wir bis zu Ihrer Abmeldung, Bewertungen bis zur Löschung auf Ihren Wunsch und Markenkonten bis zu ihrer Schließung.</p>
<h2>14. Ihre Rechte</h2>
<p>Sie haben das Recht auf Auskunft, Berichtigung, Löschung, Einschränkung der Verarbeitung und Datenübertragbarkeit (Art. 15 bis 20 DSGVO). <strong>Einer Verarbeitung auf Grundlage berechtigter Interessen können Sie widersprechen (Art. 21 DSGVO).</strong> Eine Einwilligung können Sie jederzeit für die Zukunft widerrufen. Schreiben Sie dafür an <a class="link" href="mailto:{{ $c['email'] }}">{{ $c['email'] }}</a>. Sie können sich außerdem bei einer Datenschutzaufsichtsbehörde beschweren, zum Beispiel an Ihrem Wohnort.</p><p>Es gibt keine automatisierte Entscheidung mit rechtlicher Wirkung für Sie.</p>
<p class="meta">Stand: Dezember 2026</p>
@endif
</div>
</main>
@endsection
