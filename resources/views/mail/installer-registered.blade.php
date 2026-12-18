Ein Fachbetrieb hat sich eingetragen und wartet auf Prüfung:

{{ $installer->name }} ({{ $installer->city }})
E-Mail: {{ $installer->email }} · Telefon: {{ $installer->phone ?: '–' }} · Web: {{ $installer->website ?: '–' }}
Spezialisierungen: {{ implode(', ', $installer->specialties ?? []) }}

Freigeben im Admin-Bereich unter „Fachbetriebe“.
