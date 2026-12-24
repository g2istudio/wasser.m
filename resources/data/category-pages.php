<?php

/*
 * Texts and product selection of the landing pages /kategorien/{key} (App\Support\CategoryPages).
 * "categories": slugs of App\Support\Taxonomy; "pattern": matched against name, slug and imported category label.
 * Statements about the technology are general; values of single devices come from the database.
 */
return [
    'umkehrosmoseanlagen' => [
        'icon' => '💧', 'categories' => ['under-sink-ro', 'direct-flow-ro', 'countertop-ro'],
        'de' => [
            'name' => 'Umkehrosmoseanlagen', 'short' => 'Alle Bauarten im Vergleich',
            'title' => 'Umkehrosmoseanlagen vergleichen: Preise, Daten, Kosten | WASSER.MARKET',
            'description' => 'Umkehrosmoseanlagen für zu Hause im Vergleich: Untertisch, tanklos und Auftisch mit Preisen, Leistung, Filterstufen und laufenden Kosten.',
            'h1' => 'Umkehrosmoseanlagen im Vergleich',
            'lead' => 'Untertisch, tanklos oder Auftisch: Hier vergleichen Sie Umkehrosmoseanlagen für den Haushalt nach Preis, Leistung, Filterstufen und laufenden Kosten.',
            'intro' => [
                'Eine Umkehrosmoseanlage drückt Leitungswasser durch eine sehr feine Membran. Gelöste Stoffe wie Kalk, Nitrat, Schwermetalle und viele organische Verbindungen bleiben zum großen Teil zurück und werden mit dem Abwasser ausgespült.',
                'Die Bauarten unterscheiden sich vor allem im Platzbedarf. Untertischanlagen mit Tank halten einen Vorrat bereit, tanklose Anlagen filtern direkt beim Zapfen, Auftischgeräte stehen auf der Arbeitsplatte und kommen oft ohne festen Wasseranschluss aus.',
            ],
            'checks' => [
                ['Leistung', 'Die Angabe in GPD (Gallonen pro Tag) beschreibt die Membran. 400 GPD entsprechen rechnerisch etwa 1 Liter pro Minute, im Alltag ist es je nach Druck und Temperatur weniger.'],
                ['Abwasserverhältnis', 'Es zeigt, wie viel Wasser für einen Liter Filtrat abfließt. Achten Sie darauf, in welcher Reihenfolge der Hersteller die Zahlen nennt.'],
                ['Laufende Kosten', 'Vorfilter und Membran müssen regelmäßig ersetzt werden. Über fünf Jahre kann das einen großen Teil der Gesamtkosten ausmachen.'],
                ['Remineralisierung', 'Osmosewasser enthält kaum Mineralien. Wer den Geschmack anpassen möchte, wählt ein Gerät mit Remineralisierungsstufe.'],
                ['Wasserdruck', 'Bei niedrigem Leitungsdruck ist eine Anlage mit eingebauter Pumpe sinnvoll.'],
            ],
            'faq' => [
                ['Welche Umkehrosmoseanlage passt in eine Mietwohnung?', 'Ein Auftischgerät mit eigenem Wassertank braucht meist nur eine Steckdose und lässt sich beim Umzug mitnehmen. Für eine Untertischanlage sind ein Wasseranschluss und ein Abfluss nötig.'],
                ['Entfernt Umkehrosmose PFAS?', 'Umkehrosmose gehört zu den Verfahren, die PFAS deutlich reduzieren können. Wie viel ein bestimmtes Gerät schafft, belegt nur ein Prüfbericht für genau dieses Modell.'],
                ['Wie oft wird die Membran gewechselt?', 'Viele Hersteller nennen ein bis drei Jahre, für Vorfilter meist sechs bis zwölf Monate. Entscheidend sind die Angaben zum Gerät und die Wasserqualität.'],
            ],
        ],
        'en' => [
            'name' => 'Reverse osmosis systems', 'short' => 'All designs compared',
            'title' => 'Compare reverse osmosis systems: prices, data, costs | WASSER.MARKET',
            'description' => 'Home reverse osmosis systems compared: under-sink, tankless and countertop models with prices, capacity, filter stages and running costs.',
            'h1' => 'Reverse osmosis systems compared',
            'lead' => 'Under-sink, tankless or countertop: compare reverse osmosis systems for the home by price, capacity, filter stages and running costs.',
            'intro' => [
                'A reverse osmosis system pushes tap water through a very fine membrane. Dissolved substances such as limescale, nitrate, heavy metals and many organic compounds are largely held back and flushed away with the waste water.',
                'The designs differ mainly in the space they need. Under-sink systems with a tank keep a supply ready, tankless systems filter while you draw water, and countertop units stand on the worktop and often need no fixed water connection.',
            ],
            'checks' => [
                ['Capacity', 'The figure in GPD (gallons per day) describes the membrane. 400 GPD is about 1 litre per minute on paper; in daily use it is less, depending on pressure and temperature.'],
                ['Waste water ratio', 'It shows how much water drains away for one litre of filtered water. Check in which order the manufacturer states the numbers.'],
                ['Running costs', 'Pre-filters and membrane have to be replaced regularly. Over five years this can be a large part of the total cost.'],
                ['Remineralisation', 'Osmosis water contains hardly any minerals. If you want to adjust the taste, choose a device with a remineralisation stage.'],
                ['Water pressure', 'With low mains pressure, a system with a built-in pump makes sense.'],
            ],
            'faq' => [
                ['Which reverse osmosis system suits a rented flat?', 'A countertop unit with its own water tank usually needs only a socket and moves with you. An under-sink system needs a water connection and a drain.'],
                ['Does reverse osmosis remove PFAS?', 'Reverse osmosis is one of the methods that can reduce PFAS considerably. How much a particular device achieves is only shown by a test report for exactly that model.'],
                ['How often is the membrane replaced?', 'Many manufacturers state one to three years, and usually six to twelve months for pre-filters. The device data and your water quality decide.'],
            ],
        ],
    ],
    'untertisch-umkehrosmose' => [
        'icon' => '◫', 'categories' => ['under-sink-ro'],
        'de' => [
            'name' => 'Untertisch-Umkehrosmose', 'short' => 'Unsichtbar unter der Spüle',
            'title' => 'Untertisch-Umkehrosmoseanlagen vergleichen | WASSER.MARKET',
            'description' => 'Untertisch-Umkehrosmoseanlagen im Vergleich: Modelle mit Preis, Leistung, Filterstufen und Jahreskosten, dazu Hinweise zu Platz, Anschluss und Tank.',
            'h1' => 'Untertisch-Umkehrosmoseanlagen',
            'lead' => 'Osmoseanlagen für den Unterschrank: Modelle, Preise und Betriebskosten im Überblick, mit den Punkten, die Sie vor dem Einbau klären sollten.',
            'intro' => [
                'Eine Untertischanlage verschwindet im Schrank unter der Spüle. Sie wird an die Kaltwasserleitung und an den Abfluss angeschlossen, das gefilterte Wasser kommt aus einem eigenen Hahn oder aus einer Mehrwege-Armatur.',
                'Klassische Anlagen arbeiten mit einem Vorratstank. So steht sofort Wasser bereit, auch wenn die Membran selbst langsam filtert. Der Tank braucht dafür Platz und sollte regelmäßig hygienisch gewartet werden.',
            ],
            'checks' => [
                ['Platz im Unterschrank', 'Messen Sie Breite, Tiefe und Höhe, auch neben Siphon und Mülleimer. Bei Anlagen mit Tank zählt dieser zusätzlich.'],
                ['Anschlüsse', 'Nötig sind Kaltwasser und Abfluss, bei Modellen mit Pumpe oder Display auch eine Steckdose.'],
                ['Wasserhahn', 'Prüfen Sie, ob ein Hahn beiliegt und ob Ihre Arbeitsplatte dafür eine Bohrung zulässt.'],
                ['Ersatzfilter', 'Standardkartuschen gibt es von mehreren Anbietern, Wechselkartuschen mit eigenem Verschluss oft nur vom Hersteller.'],
            ],
            'faq' => [
                ['Kann ich eine Untertischanlage selbst einbauen?', 'Viele Modelle sind für den Selbsteinbau gedacht. Arbeiten an der Trinkwasserleitung sollten Sie einem Fachbetrieb überlassen, wenn Sie unsicher sind. In einer Mietwohnung fragen Sie vorher den Vermieter.'],
                ['Mit Tank oder tanklos?', 'Mit Tank ist die Technik einfach und oft günstiger. Tanklose Anlagen sparen Platz und lagern kein Wasser, brauchen aber eine starke Membran und meist Strom.'],
                ['Was passiert bei längerer Abwesenheit?', 'Spülen Sie die Anlage nach mehreren Tagen Stillstand nach den Vorgaben des Herstellers und verwerfen Sie das erste Wasser.'],
            ],
        ],
        'en' => [
            'name' => 'Under-sink reverse osmosis', 'short' => 'Out of sight under the sink',
            'title' => 'Compare under-sink reverse osmosis systems | WASSER.MARKET',
            'description' => 'Under-sink reverse osmosis systems compared: models with price, capacity, filter stages and yearly costs, plus notes on space, connections and tank.',
            'h1' => 'Under-sink reverse osmosis systems',
            'lead' => 'Osmosis systems for the kitchen cabinet: models, prices and running costs at a glance, with the points to settle before installation.',
            'intro' => [
                'An under-sink system disappears into the cabinet below the sink. It is connected to the cold water line and the drain, and the filtered water comes from a separate tap or a multi-way tap.',
                'Classic systems work with a storage tank. Water is ready at once even though the membrane itself filters slowly. The tank needs space and regular hygienic maintenance.',
            ],
            'checks' => [
                ['Space in the cabinet', 'Measure width, depth and height, also next to the siphon and the bin. The tank comes on top.'],
                ['Connections', 'You need cold water and a drain, and a socket for models with a pump or display.'],
                ['Tap', 'Check whether a tap is included and whether your worktop allows a hole for it.'],
                ['Replacement filters', 'Standard cartridges are sold by several suppliers; cartridges with their own lock often only by the manufacturer.'],
            ],
            'faq' => [
                ['Can I install an under-sink system myself?', 'Many models are made for self-installation. Leave work on the drinking water line to a professional if you are unsure. In a rented flat, ask the landlord first.'],
                ['With a tank or tankless?', 'With a tank the technology is simple and often cheaper. Tankless systems save space and store no water, but need a strong membrane and usually electricity.'],
                ['What about longer absences?', 'After several days without use, flush the system as the manufacturer describes and discard the first water.'],
            ],
        ],
    ],
    'tanklose-umkehrosmose' => [
        'icon' => '⇶', 'categories' => ['direct-flow-ro'],
        'de' => [
            'name' => 'Tanklose Umkehrosmose', 'short' => 'Direct Flow ohne Vorratstank',
            'title' => 'Tanklose Umkehrosmoseanlagen (Direct Flow) | WASSER.MARKET',
            'description' => 'Direct-Flow-Osmoseanlagen ohne Tank im Vergleich: Preise, GPD-Leistung, Filterstufen und Jahreskosten der Modelle in unserer Datenbank.',
            'h1' => 'Tanklose Umkehrosmoseanlagen (Direct Flow)',
            'lead' => 'Direct-Flow-Anlagen filtern das Wasser erst beim Zapfen. Vergleichen Sie Leistung, Preis und Folgekosten der tanklosen Modelle.',
            'intro' => [
                'Tanklose Osmoseanlagen haben eine große Membran und in der Regel eine Pumpe. Das Wasser wird frisch gefiltert, wenn Sie den Hahn öffnen, und steht nicht in einem Tank.',
                'Dadurch bleibt mehr Platz im Unterschrank. Im Gegenzug hängt der Durchfluss direkt von der Membranleistung ab, und ohne Strom arbeiten die meisten Geräte nicht.',
            ],
            'checks' => [
                ['Membranleistung', 'Je höher die GPD-Zahl, desto schneller füllt sich das Glas. Vergleichen Sie zusätzlich die Angabe in Litern pro Minute, wenn der Hersteller sie nennt.'],
                ['Erstes Wasser', 'Nach einer Pause kann der TDS-Wert im ersten Glas höher sein. Manche Geräte spülen automatisch oder führen dieses Wasser zurück.'],
                ['Geräusch', 'Die Pumpe läuft während des Zapfens. Ein dB-Wert hilft beim Vergleich, ist aber nicht bei allen Geräten veröffentlicht.'],
                ['Filterkosten', 'Kombikartuschen sind schnell gewechselt, dafür oft an den Hersteller gebunden.'],
            ],
            'faq' => [
                ['Wie viel GPD brauche ich?', 'Rechnerisch liefern 400 GPD etwa 1 Liter pro Minute und 800 GPD etwa 2 Liter pro Minute. Für ein Glas Wasser reicht die kleinere Stufe, für große Töpfe ist mehr Leistung bequemer.'],
                ['Braucht eine tanklose Anlage Strom?', 'Die meisten ja, weil eine Pumpe den nötigen Druck erzeugt. Einzelne Modelle arbeiten nur mit dem Leitungsdruck.'],
                ['Ist tanklos hygienischer?', 'Es entfällt der Vorratstank, in dem Wasser steht. Filterwechsel und Spülen nach längeren Pausen bleiben trotzdem nötig.'],
            ],
        ],
        'en' => [
            'name' => 'Tankless reverse osmosis', 'short' => 'Direct flow without a tank',
            'title' => 'Tankless reverse osmosis systems (direct flow) | WASSER.MARKET',
            'description' => 'Direct-flow osmosis systems without a tank compared: prices, GPD capacity, filter stages and yearly costs of the models in our database.',
            'h1' => 'Tankless reverse osmosis systems (direct flow)',
            'lead' => 'Direct-flow systems filter the water as you draw it. Compare capacity, price and follow-up costs of the tankless models.',
            'intro' => [
                'Tankless osmosis systems have a large membrane and usually a pump. The water is filtered fresh when you open the tap and does not stand in a tank.',
                'This leaves more room in the cabinet. In return, the flow depends directly on the membrane, and most devices do not work without electricity.',
            ],
            'checks' => [
                ['Membrane capacity', 'The higher the GPD figure, the faster the glass fills. Also compare litres per minute if the manufacturer states them.'],
                ['First water', 'After a break, the TDS value of the first glass can be higher. Some devices flush automatically or recirculate this water.'],
                ['Noise', 'The pump runs while you draw water. A dB value helps to compare but is not published for every device.'],
                ['Filter costs', 'Combined cartridges are quick to replace but often tied to the manufacturer.'],
            ],
            'faq' => [
                ['How much GPD do I need?', 'On paper, 400 GPD gives about 1 litre per minute and 800 GPD about 2 litres per minute. The smaller size is enough for a glass of water; for large pots more capacity is more convenient.'],
                ['Does a tankless system need electricity?', 'Most do, because a pump builds up the pressure. A few models work with mains pressure alone.'],
                ['Is tankless more hygienic?', 'There is no storage tank with standing water. Replacing filters and flushing after longer breaks is still necessary.'],
            ],
        ],
    ],
    'auftisch-umkehrosmose' => [
        'icon' => '▣', 'categories' => ['countertop-ro'],
        'de' => [
            'name' => 'Auftisch-Umkehrosmose', 'short' => 'Ohne Einbau unter der Spüle',
            'title' => 'Auftisch-Umkehrosmoseanlagen vergleichen | WASSER.MARKET',
            'description' => 'Auftisch-Osmoseanlagen im Vergleich: Geräte für die Arbeitsplatte mit Preis, Leistung, Heiß- und Kaltwasser, Filterstufen und Jahreskosten.',
            'h1' => 'Auftisch-Umkehrosmoseanlagen',
            'lead' => 'Osmosegeräte für die Arbeitsplatte: aufstellen, Wasser einfüllen, einschalten. Vergleichen Sie Preis, Ausstattung und Folgekosten.',
            'intro' => [
                'Auftischgeräte sind die einfachste Form der Umkehrosmose. Viele Modelle haben einen abnehmbaren Wassertank und brauchen nur eine Steckdose, andere werden an den Wasserhahn angeschlossen.',
                'Einige Geräte erhitzen oder kühlen das Wasser zusätzlich. Das ist praktisch, erhöht aber Preis, Stromverbrauch und Platzbedarf.',
            ],
            'checks' => [
                ['Tankgröße', 'Der Wassertank muss von Hand nachgefüllt werden. Wie viel Trinkwasser daraus entsteht, hängt vom Abwasserverhältnis ab.'],
                ['Stellfläche', 'Beachten Sie die Höhe unter Hängeschränken und den Platz, um den Tank zu entnehmen.'],
                ['Temperaturen', 'Prüfen Sie, ob das Gerät heißes und kaltes Wasser liefert und welche Stufen es gibt.'],
                ['Reinigung', 'Tanks und Leitungen brauchen regelmäßige Pflege. Hinweise dazu stehen in der Anleitung des Herstellers.'],
            ],
            'faq' => [
                ['Braucht ein Auftischgerät einen Wasseranschluss?', 'Geräte mit eigenem Tank nicht. Einige Modelle werden jedoch fest oder über einen Adapter am Hahn angeschlossen, das steht in den technischen Daten.'],
                ['Wohin geht das Abwasser?', 'Bei Tankgeräten sammelt es sich meist im Rohwassertank, den Sie leeren und neu befüllen. Geräte mit Anschluss leiten es in die Spüle.'],
                ['Für wen lohnt sich ein Auftischgerät?', 'Für Mietwohnungen, kleine Haushalte und Büros ohne freien Unterschrank. Bei hohem Verbrauch ist eine Untertischanlage bequemer.'],
            ],
        ],
        'en' => [
            'name' => 'Countertop reverse osmosis', 'short' => 'No installation under the sink',
            'title' => 'Compare countertop reverse osmosis systems | WASSER.MARKET',
            'description' => 'Countertop osmosis systems compared: devices for the worktop with price, capacity, hot and cold water, filter stages and yearly costs.',
            'h1' => 'Countertop reverse osmosis systems',
            'lead' => 'Osmosis devices for the worktop: set up, fill with water, switch on. Compare price, features and follow-up costs.',
            'intro' => [
                'Countertop units are the simplest form of reverse osmosis. Many models have a removable water tank and need only a socket; others are connected to the tap.',
                'Some devices also heat or cool the water. This is convenient but adds to price, power consumption and size.',
            ],
            'checks' => [
                ['Tank size', 'The water tank is refilled by hand. How much drinking water it yields depends on the waste water ratio.'],
                ['Footprint', 'Mind the height below wall cabinets and the room needed to take out the tank.'],
                ['Temperatures', 'Check whether the device delivers hot and cold water and which steps it offers.'],
                ['Cleaning', 'Tanks and pipes need regular care. The manual of the manufacturer explains how.'],
            ],
            'faq' => [
                ['Does a countertop unit need a water connection?', 'Not if it has its own tank. Some models are connected permanently or with an adapter at the tap; the technical data show this.'],
                ['Where does the waste water go?', 'In tank units it usually collects in the raw water tank, which you empty and refill. Connected units drain into the sink.'],
                ['Who is a countertop unit for?', 'Rented flats, small households and offices without a free cabinet. With high consumption an under-sink system is more convenient.'],
            ],
        ],
    ],
    'trinkwasserfilter' => [
        'icon' => '◍', 'categories' => ['drinking-water-filters'],
        'de' => [
            'name' => 'Trinkwasserfilter', 'short' => 'Aktivkohle, Keramik, Ultrafiltration',
            'title' => 'Trinkwasserfilter für die Küche vergleichen | WASSER.MARKET',
            'description' => 'Trinkwasserfilter ohne Osmose im Vergleich: Untertischfilter, Auftischfilter und Hahnfilter mit Aktivkohle, Keramik oder Ultrafiltration, Preise und Daten.',
            'h1' => 'Trinkwasserfilter für Küche und Alltag',
            'lead' => 'Filter mit Aktivkohle, Keramik oder Ultrafiltration: weniger Chlor und Partikel, ohne die Mineralien vollständig zu entfernen.',
            'intro' => [
                'Nicht jeder Haushalt braucht eine Osmoseanlage. Aktivkohle verringert vor allem Chlor, Geruch, Geschmack und bestimmte organische Stoffe. Keramik und Ultrafiltration halten Partikel und je nach Porengröße auch Bakterien zurück.',
                'Diese Filter arbeiten meist ohne Strom und ohne Abwasser. Gelöste Salze wie Kalk oder Nitrat entfernen sie in der Regel kaum. Wenn es Ihnen darum geht, ist eine Osmoseanlage oder ein Ionenaustauscher das passendere Verfahren.',
            ],
            'checks' => [
                ['Ziel klären', 'Geschmack, Chlor, Partikel, Keime oder PFAS brauchen unterschiedliche Filter. Eine Wasseranalyse hilft bei der Auswahl.'],
                ['Filterfeinheit', 'Die Angabe in Mikrometern (µm) zeigt, welche Partikel zurückgehalten werden. Sie sagt nichts über gelöste Stoffe aus.'],
                ['Kapazität', 'Hersteller nennen Liter oder Monate. Gewechselt wird, sobald der erste der beiden Werte erreicht ist.'],
                ['Nachweise', 'Achten Sie auf Prüfberichte und Normen für das konkrete Modell, nicht nur für das Filtermaterial.'],
            ],
            'faq' => [
                ['Aktivkohle oder Umkehrosmose?', 'Aktivkohle reicht oft, wenn Geschmack und Chlor stören. Umkehrosmose reduziert zusätzlich gelöste Salze, verbraucht aber Wasser und meist Strom.'],
                ['Entfernt ein Trinkwasserfilter Kalk?', 'Reine Aktivkohle- und Membranfilter senken die Härte kaum. Dafür braucht es Ionenaustausch oder Umkehrosmose.'],
                ['Was passiert, wenn ich den Filter zu spät wechsle?', 'Die Wirkung lässt nach, und im Filter können sich Keime vermehren. Halten Sie das Wechselintervall des Herstellers ein.'],
            ],
        ],
        'en' => [
            'name' => 'Drinking water filters', 'short' => 'Carbon, ceramic, ultrafiltration',
            'title' => 'Compare drinking water filters for the kitchen | WASSER.MARKET',
            'description' => 'Drinking water filters without osmosis compared: under-sink, countertop and tap filters with activated carbon, ceramic or ultrafiltration, prices and data.',
            'h1' => 'Drinking water filters for kitchen and daily use',
            'lead' => 'Filters with activated carbon, ceramic or ultrafiltration: less chlorine and fewer particles, without removing the minerals completely.',
            'intro' => [
                'Not every household needs an osmosis system. Activated carbon mainly reduces chlorine, odour, taste and certain organic substances. Ceramic and ultrafiltration hold back particles and, depending on pore size, bacteria.',
                'These filters mostly work without electricity and waste water. They usually remove hardly any dissolved salts such as limescale or nitrate. If that is your goal, reverse osmosis or ion exchange is the better method.',
            ],
            'checks' => [
                ['Define the goal', 'Taste, chlorine, particles, germs or PFAS need different filters. A water analysis helps you choose.'],
                ['Filter fineness', 'The value in micrometres (µm) shows which particles are held back. It says nothing about dissolved substances.'],
                ['Capacity', 'Manufacturers state litres or months. Replace the filter when the first of the two is reached.'],
                ['Evidence', 'Look for test reports and standards for the actual model, not only for the filter material.'],
            ],
            'faq' => [
                ['Activated carbon or reverse osmosis?', 'Carbon is often enough if taste and chlorine bother you. Reverse osmosis also reduces dissolved salts but uses water and usually electricity.'],
                ['Does a drinking water filter remove limescale?', 'Plain carbon and membrane filters hardly lower hardness. That takes ion exchange or reverse osmosis.'],
                ['What if I replace the filter too late?', 'The effect decreases and germs can multiply in the filter. Keep to the interval of the manufacturer.'],
            ],
        ],
    ],
    'kannenfilter' => [
        'icon' => '◇', 'categories' => ['drinking-water-filters'],
        'pattern' => '/kannenfilter|filterkanne|filter jug|pitcher|\bjug\b|carafe|karaffe|caraffa|acalaquell/iu',
        'de' => [
            'name' => 'Kannenfilter', 'short' => 'Wasser filtern ohne Anschluss',
            'title' => 'Kannenfilter und Filterkannen vergleichen | WASSER.MARKET',
            'description' => 'Filterkannen und Schwerkraftfilter im Vergleich: Modelle mit Volumen, Filtertechnik und Preis, dazu Hinweise zu Kapazität, Hygiene und Folgekosten.',
            'h1' => 'Kannenfilter und Filterkannen',
            'lead' => 'Leitungswasser einfüllen, durchlaufen lassen, trinken: Filterkannen im Überblick, mit Technik, Volumen und Folgekosten.',
            'intro' => [
                'Ein Kannenfilter braucht weder Anschluss noch Strom. Das Wasser läuft durch die Schwerkraft durch eine Kartusche, meist mit Aktivkohle und oft mit Ionenaustauscher gegen Kalk.',
                'Der Anschaffungspreis ist niedrig, die Kartuschen kosten dafür laufend Geld. Rechnen Sie deshalb die Filter eines Jahres in den Vergleich ein.',
            ],
            'checks' => [
                ['Volumen', 'Das Gesamtvolumen enthält auch den Einfülltrichter. Entscheidend ist die Menge gefiltertes Wasser.'],
                ['Kartuschenkosten', 'Vergleichen Sie Preis und Literleistung der Kartusche. Bei hartem Wasser ist sie schneller erschöpft.'],
                ['Hygiene', 'Gefiltertes Wasser gehört in den Kühlschrank und sollte innerhalb eines Tages verbraucht werden.'],
                ['Kühlschranktür', 'Messen Sie nach, ob die Kanne in das Türfach passt.'],
            ],
            'faq' => [
                ['Was filtert eine Filterkanne?', 'Vor allem Chlor, Geruch und einen Teil des Kalks. Ob weitere Stoffe reduziert werden, hängt von der Kartusche ab und sollte durch einen Prüfbericht belegt sein.'],
                ['Wie oft wechselt man die Kartusche?', 'Viele Hersteller empfehlen etwa alle vier Wochen. Maßgeblich ist die Angabe zur jeweiligen Kartusche.'],
                ['Kanne oder fester Filter?', 'Bei ein bis zwei Litern am Tag ist eine Kanne praktisch. Wer mehr braucht, spart mit einem Untertischfilter Arbeit und oft Folgekosten.'],
            ],
        ],
        'en' => [
            'name' => 'Filter jugs', 'short' => 'Filter water without a connection',
            'title' => 'Compare water filter jugs | WASSER.MARKET',
            'description' => 'Filter jugs and gravity filters compared: models with volume, filter technology and price, plus notes on capacity, hygiene and follow-up costs.',
            'h1' => 'Water filter jugs',
            'lead' => 'Fill in tap water, let it run through, drink: filter jugs at a glance, with technology, volume and follow-up costs.',
            'intro' => [
                'A filter jug needs neither a connection nor electricity. Gravity moves the water through a cartridge, usually with activated carbon and often with ion exchange against limescale.',
                'The purchase price is low, but the cartridges cost money all the time. Include one year of filters in your comparison.',
            ],
            'checks' => [
                ['Volume', 'The total volume includes the funnel. What counts is the amount of filtered water.'],
                ['Cartridge costs', 'Compare price and litres per cartridge. Hard water uses it up faster.'],
                ['Hygiene', 'Keep filtered water in the fridge and use it within a day.'],
                ['Fridge door', 'Measure whether the jug fits into the door shelf.'],
            ],
            'faq' => [
                ['What does a filter jug remove?', 'Mainly chlorine, odour and part of the limescale. Whether other substances are reduced depends on the cartridge and should be shown by a test report.'],
                ['How often is the cartridge replaced?', 'Many manufacturers recommend about every four weeks. The data of the cartridge decide.'],
                ['Jug or fixed filter?', 'For one or two litres a day a jug is practical. If you need more, an under-sink filter saves work and often follow-up costs.'],
            ],
        ],
    ],
    'duschfilter' => [
        'icon' => '🚿', 'categories' => null,
        'pattern' => '/dusch|shower|douche|ducha\b|doccia/iu',
        'de' => [
            'name' => 'Duschfilter', 'short' => 'Weniger Chlor und Partikel',
            'title' => 'Duschfilter vergleichen: Modelle und Preise | WASSER.MARKET',
            'description' => 'Duschfilter im Vergleich: Modelle gegen Chlor, Kalk und Legionellen mit Preisen und Daten. Was die Filter leisten und wo ihre Grenzen liegen.',
            'h1' => 'Duschfilter im Vergleich',
            'lead' => 'Filter für die Dusche gegen Chlor, Partikel oder Keime: Modelle, Preise und realistische Erwartungen.',
            'intro' => [
                'Duschfilter sitzen zwischen Armatur und Schlauch oder direkt im Duschkopf. Je nach Füllung verringern sie Chlor, halten Partikel zurück oder dienen als Schutz vor Legionellen.',
                'Wichtig ist der Unterschied: Ein Filter gegen Chlor ist kein Legionellenfilter. Dafür braucht es eine sehr feine, dafür geprüfte Membran mit kurzem Wechselintervall.',
            ],
            'checks' => [
                ['Zweck', 'Chlor, Kalk, Rost oder Legionellen: Wählen Sie den Filter nach dem Problem, nicht nach der Zahl der Filterstufen.'],
                ['Gewinde', 'In Deutschland ist an Schlauch und Armatur meist G 1/2 Zoll üblich. Prüfen Sie es vor dem Kauf.'],
                ['Durchfluss', 'Ein feiner Filter kann den Wasserstrahl spürbar schwächen, vor allem bei wenig Leitungsdruck.'],
                ['Wechselintervall', 'Warmes Wasser und tägliches Duschen verbrauchen die Kartusche schnell. Rechnen Sie die Jahreskosten aus.'],
            ],
            'faq' => [
                ['Hilft ein Duschfilter gegen Kalk?', 'Kleine Duschfilter senken die Wasserhärte meist kaum, weil das Wasser zu schnell hindurchfließt. Dauerhaft weiches Wasser liefert eine Enthärtungsanlage.'],
                ['Schützt ein Duschfilter vor Legionellen?', 'Nur wenn er ausdrücklich dafür geprüft ist und rechtzeitig gewechselt wird. Er ersetzt nicht die Sanierung einer belasteten Anlage.'],
                ['Ist ein Duschfilter in Deutschland nötig?', 'Leitungswasser wird hier streng überwacht und oft nur wenig oder gar nicht gechlort. Ein Filter ist deshalb meist eine Komfortfrage.'],
            ],
        ],
        'en' => [
            'name' => 'Shower filters', 'short' => 'Less chlorine and fewer particles',
            'title' => 'Compare shower filters: models and prices | WASSER.MARKET',
            'description' => 'Shower filters compared: models against chlorine, limescale and legionella with prices and data. What the filters can do and where their limits are.',
            'h1' => 'Shower filters compared',
            'lead' => 'Shower filters against chlorine, particles or germs: models, prices and realistic expectations.',
            'intro' => [
                'Shower filters sit between tap and hose or directly in the shower head. Depending on the filling they reduce chlorine, hold back particles or protect against legionella.',
                'The difference matters: a chlorine filter is not a legionella filter. That takes a very fine membrane tested for the purpose, with a short replacement interval.',
            ],
            'checks' => [
                ['Purpose', 'Chlorine, limescale, rust or legionella: choose the filter by the problem, not by the number of stages.'],
                ['Thread', 'In Germany, G 1/2 inch is common on hose and tap. Check before you buy.'],
                ['Flow', 'A fine filter can weaken the jet noticeably, especially with low mains pressure.'],
                ['Replacement interval', 'Warm water and daily showers use up the cartridge quickly. Work out the yearly costs.'],
            ],
            'faq' => [
                ['Does a shower filter help against limescale?', 'Small shower filters usually hardly lower water hardness because the water runs through too fast. A softener delivers permanently soft water.'],
                ['Does a shower filter protect against legionella?', 'Only if it is explicitly tested for this and replaced in time. It does not replace the repair of a contaminated installation.'],
                ['Is a shower filter necessary in Germany?', 'Tap water is strictly monitored there and often contains little or no chlorine. A filter is mostly a matter of comfort.'],
            ],
        ],
    ],
    'hauswasserfilter' => [
        'icon' => '⌂', 'categories' => ['whole-house'],
        'de' => [
            'name' => 'Hauswasserfilter', 'short' => 'Aufbereitung für das ganze Haus',
            'title' => 'Hauswasserfilter vergleichen: Modelle und Daten | WASSER.MARKET',
            'description' => 'Hauswasserfilter im Vergleich: Rückspülfilter, Kartuschenfilter und Aktivkohlesysteme für das ganze Haus mit Durchfluss, Preisen und Kaufkriterien.',
            'h1' => 'Hauswasserfilter für das ganze Haus',
            'lead' => 'Filter am Hausanschluss schützen Leitungen, Armaturen und Geräte. Vergleichen Sie Bauart, Durchfluss und Wartung.',
            'intro' => [
                'Ein Hauswasserfilter sitzt hinter dem Wasserzähler und behandelt das gesamte Wasser. In der einfachsten Form hält er Sand, Rost und andere Partikel zurück, größere Systeme enthalten zusätzlich Aktivkohle oder andere Filtermedien.',
                'Er ist kein Ersatz für einen Trinkwasserfilter in der Küche. Partikelfilter verändern weder Kalk noch Nitrat oder andere gelöste Stoffe.',
            ],
            'checks' => [
                ['Durchfluss und Anschluss', 'Der Filter muss zum Rohrdurchmesser und zum Spitzenverbrauch im Haus passen, sonst sinkt der Druck.'],
                ['Bauart', 'Rückspülfilter werden gespült und lange weiterverwendet, bei Kartuschenfiltern wird das Element ersetzt.'],
                ['Eigener Brunnen', 'Brunnenwasser braucht zuerst eine Analyse. Eisen, Mangan oder Keime verlangen eine eigene Aufbereitung.'],
                ['Wartung', 'Notieren Sie die Intervalle für Rückspülung oder Wechsel. Vernachlässigte Filter können verkeimen.'],
            ],
            'faq' => [
                ['Ist ein Hauswasserfilter Pflicht?', 'Die technischen Regeln für Trinkwasserinstallationen in Deutschland sehen einen mechanischen Filter am Hausanschluss vor. Ein Installationsbetrieb kann sagen, was bei Ihnen gilt.'],
                ['Wer darf ihn einbauen?', 'Arbeiten an der Trinkwasserinstallation gehören in die Hand eines eingetragenen Installationsbetriebs.'],
                ['Hilft er gegen Kalk?', 'Nein, dafür ist eine Enthärtungsanlage nötig. Beide lassen sich hintereinander einbauen, der Filter kommt zuerst.'],
            ],
        ],
        'en' => [
            'name' => 'Whole-house filters', 'short' => 'Treatment for the whole house',
            'title' => 'Compare whole-house water filters | WASSER.MARKET',
            'description' => 'Whole-house water filters compared: backwash filters, cartridge filters and carbon systems for the entire home with flow, prices and buying criteria.',
            'h1' => 'Whole-house water filters',
            'lead' => 'Filters at the house connection protect pipes, taps and appliances. Compare design, flow and maintenance.',
            'intro' => [
                'A whole-house filter sits behind the water meter and treats all water. In its simplest form it holds back sand, rust and other particles; larger systems also contain activated carbon or other media.',
                'It does not replace a drinking water filter in the kitchen. Particle filters change neither limescale nor nitrate or other dissolved substances.',
            ],
            'checks' => [
                ['Flow and connection', 'The filter has to match the pipe diameter and the peak demand of the house, otherwise the pressure drops.'],
                ['Design', 'Backwash filters are rinsed and used for a long time; in cartridge filters the element is replaced.'],
                ['Private well', 'Well water needs an analysis first. Iron, manganese or germs require their own treatment.'],
                ['Maintenance', 'Note the intervals for backwashing or replacement. Neglected filters can become contaminated.'],
            ],
            'faq' => [
                ['Is a whole-house filter mandatory?', 'The technical rules for drinking water installations in Germany provide for a mechanical filter at the house connection. A plumber can tell you what applies to you.'],
                ['Who may install it?', 'In Germany, work on the drinking water installation belongs in the hands of a registered plumbing company.'],
                ['Does it help against limescale?', 'No, that takes a water softener. Both can be installed in a row, with the filter first.'],
            ],
        ],
    ],
    'wasserenthaerter' => [
        'icon' => '≈', 'categories' => ['water-softeners'],
        'de' => [
            'name' => 'Wasserenthärter', 'short' => 'Weniger Kalk im ganzen Haus',
            'title' => 'Wasserenthärter und Enthärtungsanlagen vergleichen | WASSER.MARKET',
            'description' => 'Enthärtungsanlagen im Vergleich: Modelle mit Durchfluss, Salzverbrauch und Preis. So finden Sie die passende Größe für Haushalt und Wasserhärte.',
            'h1' => 'Wasserenthärter und Enthärtungsanlagen',
            'lead' => 'Enthärtungsanlagen gegen Kalk: Modelle, Größen und Salzverbrauch im Vergleich, mit Hilfe zur Auswahl nach Wasserhärte.',
            'intro' => [
                'Die meisten Enthärtungsanlagen arbeiten mit Ionenaustausch. Ein Harz tauscht Calcium und Magnesium gegen Natrium aus und wird regelmäßig mit Salz regeneriert.',
                'Ob sich eine Anlage lohnt, hängt von der Wasserhärte ab. In Deutschland gilt Wasser ab 14 °dH als hart. Den Wert nennt Ihr Wasserversorger.',
            ],
            'checks' => [
                ['Größe', 'Entscheidend sind Personenzahl, Wasserverbrauch und Härte. Eine zu kleine Anlage regeneriert zu oft, eine zu große zu selten.'],
                ['Regeneration', 'Mengengesteuerte Anlagen regenerieren nach Verbrauch und sparen gegenüber einer reinen Zeitsteuerung Salz und Wasser.'],
                ['Ein oder zwei Säulen', 'Anlagen mit zwei Harzsäulen liefern auch während der Regeneration weiches Wasser.'],
                ['Resthärte', 'Üblich ist ein Verschnitt auf eine mittlere Resthärte statt vollständig enthärtetem Wasser.'],
            ],
            'faq' => [
                ['Kann man enthärtetes Wasser trinken?', 'Grundsätzlich ja, wenn der Grenzwert der Trinkwasserverordnung für Natrium von 200 mg/l eingehalten wird. Wer sich natriumarm ernähren muss, fragt vorher ärztlich nach.'],
                ['Wie viel Salz braucht eine Anlage?', 'Das hängt von Härte, Verbrauch und Anlage ab. Bei vielen Modellen steht der Salzverbrauch pro Regeneration in den technischen Daten.'],
                ['Funktionieren Geräte ohne Salz?', 'Solche Geräte entfernen den Kalk nicht, sondern sollen seine Ablagerung verringern. Lassen Sie sich die Wirkung durch eine unabhängige Prüfung belegen.'],
            ],
        ],
        'en' => [
            'name' => 'Water softeners', 'short' => 'Less limescale in the whole house',
            'title' => 'Compare water softeners | WASSER.MARKET',
            'description' => 'Water softeners compared: models with flow, salt consumption and price. How to find the right size for your household and water hardness.',
            'h1' => 'Water softeners',
            'lead' => 'Softeners against limescale: models, sizes and salt consumption compared, with help for choosing by water hardness.',
            'intro' => [
                'Most softeners work with ion exchange. A resin exchanges calcium and magnesium for sodium and is regenerated regularly with salt.',
                'Whether a system pays off depends on water hardness. In Germany, water above 14 °dH counts as hard. Your water supplier publishes the value.',
            ],
            'checks' => [
                ['Size', 'The number of people, water consumption and hardness decide. A system that is too small regenerates too often, one that is too large too rarely.'],
                ['Regeneration', 'Volume-controlled systems regenerate by consumption and save salt and water compared with a plain timer.'],
                ['One or two columns', 'Systems with two resin columns deliver soft water even during regeneration.'],
                ['Residual hardness', 'It is common to blend to a medium residual hardness instead of softening completely.'],
            ],
            'faq' => [
                ['Can you drink softened water?', 'In principle yes, if the German drinking water limit for sodium of 200 mg/l is kept. Anyone on a low-sodium diet should ask a doctor first.'],
                ['How much salt does a system need?', 'It depends on hardness, consumption and the system. For many models the technical data state the salt per regeneration.'],
                ['Do salt-free devices work?', 'Such devices do not remove limescale but are meant to reduce deposits. Ask for independent test evidence.'],
            ],
        ],
    ],
    'wasserspender' => [
        'icon' => '♨', 'categories' => ['water-dispensers'],
        'de' => [
            'name' => 'Wasserspender', 'short' => 'Heiß, kalt oder mit Sprudel',
            'title' => 'Wasserspender mit Filter vergleichen | WASSER.MARKET',
            'description' => 'Wasserspender mit Filter für Küche und Büro im Vergleich: heißes, kaltes oder sprudelndes Wasser, Preise, Leistung und Anschluss.',
            'h1' => 'Wasserspender mit Filter',
            'lead' => 'Gefiltertes Wasser heiß, gekühlt oder mit Kohlensäure: Geräte für Küche und Büro im Vergleich.',
            'intro' => [
                'Wasserspender verbinden Filter und Ausgabe in einem Gerät. Je nach Modell kommt das Wasser gekühlt, heiß oder mit Kohlensäure.',
                'Leitungsgebundene Geräte werden an die Wasserleitung angeschlossen und müssen nicht nachgefüllt werden. Tankgeräte sind mobiler, brauchen aber mehr Handarbeit.',
            ],
            'checks' => [
                ['Bedarf', 'Für Büros zählt, wie viel gekühltes Wasser pro Stunde bereitsteht. Im Haushalt reicht meist ein kleineres Gerät.'],
                ['Filtertechnik', 'Prüfen Sie, ob das Gerät mit Aktivkohle, Ultrafiltration oder Umkehrosmose arbeitet. Davon hängt ab, was es entfernt.'],
                ['Kohlensäure', 'Sprudelgeräte brauchen CO₂-Flaschen. Planen Sie Platz und Austausch ein.'],
                ['Hygiene', 'Auslauf und Leitungen müssen regelmäßig gereinigt werden, im gewerblichen Einsatz nach einem festen Plan.'],
            ],
            'faq' => [
                ['Welcher Wasserspender eignet sich fürs Büro?', 'Ein leitungsgebundenes Gerät erspart das Schleppen von Behältern. Achten Sie auf Kühlleistung, Wartungsvertrag und Reinigung.'],
                ['Wie hoch ist der Stromverbrauch?', 'Kühlung und Heißwasser verbrauchen auch im Standby Strom. Vergleichen Sie die Angabe des Herstellers in Watt oder kWh.'],
                ['Braucht ein Wasserspender einen Abfluss?', 'Geräte mit Umkehrosmose und festem Anschluss in der Regel ja, reine Filtergeräte meist nicht.'],
            ],
        ],
        'en' => [
            'name' => 'Water dispensers', 'short' => 'Hot, cold or sparkling',
            'title' => 'Compare water dispensers with filter | WASSER.MARKET',
            'description' => 'Water dispensers with filter for kitchen and office compared: hot, cold or sparkling water, prices, capacity and connection.',
            'h1' => 'Water dispensers with filter',
            'lead' => 'Filtered water hot, chilled or sparkling: devices for kitchen and office compared.',
            'intro' => [
                'Water dispensers combine filter and outlet in one device. Depending on the model, the water comes chilled, hot or sparkling.',
                'Mains-fed devices are connected to the water line and need no refilling. Tank devices are more mobile but take more manual work.',
            ],
            'checks' => [
                ['Demand', 'For offices, the amount of chilled water per hour counts. At home a smaller device is usually enough.'],
                ['Filter technology', 'Check whether the device uses activated carbon, ultrafiltration or reverse osmosis. This decides what it removes.'],
                ['Carbonation', 'Sparkling devices need CO₂ cylinders. Plan space and replacement.'],
                ['Hygiene', 'Outlet and pipes need regular cleaning, in commercial use on a fixed schedule.'],
            ],
            'faq' => [
                ['Which water dispenser suits an office?', 'A mains-fed device saves carrying containers. Look at cooling capacity, maintenance contract and cleaning.'],
                ['How much power does it use?', 'Cooling and hot water use electricity even in standby. Compare the watt or kWh figures of the manufacturers.'],
                ['Does a water dispenser need a drain?', 'Devices with reverse osmosis and a fixed connection usually do, plain filter devices mostly not.'],
            ],
        ],
    ],
    'uv-systeme' => [
        'icon' => 'UV', 'categories' => ['whole-house', 'drinking-water-filters', 'commercial'],
        'pattern' => '/\buv\b|uv-|ultraviol/iu',
        'de' => [
            'name' => 'UV-Systeme', 'short' => 'Schutz vor Keimen ohne Chemie',
            'title' => 'UV-Wasserdesinfektion: Systeme vergleichen | WASSER.MARKET',
            'description' => 'UV-Systeme zur Wasserdesinfektion im Vergleich: Modelle, Durchfluss und Einsatz bei Brunnenwasser, dazu Hinweise zu Lampenwechsel und Vorfiltern.',
            'h1' => 'UV-Systeme zur Wasserdesinfektion',
            'lead' => 'UV-C-Licht macht Bakterien und Viren unschädlich, ohne dem Wasser etwas zuzusetzen. Vergleichen Sie Systeme und ihre Voraussetzungen.',
            'intro' => [
                'In einem UV-System fließt das Wasser an einer UV-C-Quelle vorbei. Das Licht schädigt das Erbgut von Mikroorganismen, sodass sie sich nicht mehr vermehren können.',
                'UV entfernt keine Stoffe aus dem Wasser. Metalle, Nitrat, Kalk oder PFAS bleiben unverändert. Trübes Wasser schwächt die Wirkung, deshalb gehört ein Feinfilter davor.',
            ],
            'checks' => [
                ['UV-Dosis', 'Für Trinkwasser wird häufig eine Dosis von 400 J/m² (40 mJ/cm²) als Maßstab genannt. Sie gilt nur bis zum angegebenen Durchfluss.'],
                ['Durchfluss', 'Fließt mehr Wasser als vorgesehen, sinkt die Dosis. Wählen Sie das System nach dem Spitzenverbrauch.'],
                ['Lampenwechsel', 'UV-Lampen verlieren an Leistung, auch wenn sie noch leuchten. Üblich ist ein Wechsel etwa einmal im Jahr.'],
                ['Vorfilter', 'Partikel, Eisen und Mangan müssen vorher entfernt werden.'],
            ],
            'faq' => [
                ['Wann ist ein UV-System sinnvoll?', 'Vor allem bei eigenem Brunnen, Regenwasser oder nachgewiesener Keimbelastung. Bei öffentlichem Leitungswasser ist es selten nötig.'],
                ['Hilft UV gegen Legionellen?', 'UV-C wirkt auf Legionellen im vorbeifließenden Wasser, nicht auf Biofilme in den Leitungen dahinter.'],
                ['Verändert UV den Geschmack?', 'Nein, dem Wasser wird nichts zugesetzt und nichts entzogen.'],
            ],
        ],
        'en' => [
            'name' => 'UV systems', 'short' => 'Protection from germs without chemicals',
            'title' => 'UV water disinfection: compare systems | WASSER.MARKET',
            'description' => 'UV water disinfection systems compared: models, flow and use with well water, plus notes on lamp replacement and pre-filters.',
            'h1' => 'UV systems for water disinfection',
            'lead' => 'UV-C light makes bacteria and viruses harmless without adding anything to the water. Compare systems and their requirements.',
            'intro' => [
                'In a UV system the water flows past a UV-C source. The light damages the genetic material of microorganisms so that they can no longer multiply.',
                'UV removes nothing from the water. Metals, nitrate, limescale or PFAS stay unchanged. Cloudy water weakens the effect, so a fine filter belongs in front.',
            ],
            'checks' => [
                ['UV dose', 'For drinking water, a dose of 400 J/m² (40 mJ/cm²) is often named as the benchmark. It only holds up to the stated flow.'],
                ['Flow', 'If more water flows than intended, the dose drops. Choose the system by peak demand.'],
                ['Lamp replacement', 'UV lamps lose power even if they still glow. Replacement about once a year is common.'],
                ['Pre-filter', 'Particles, iron and manganese have to be removed first.'],
            ],
            'faq' => [
                ['When does a UV system make sense?', 'Mainly with a private well, rainwater or proven contamination with germs. It is rarely needed for public tap water.'],
                ['Does UV help against legionella?', 'UV-C acts on legionella in the water flowing past, not on biofilms in the pipes behind it.'],
                ['Does UV change the taste?', 'No, nothing is added to the water and nothing is removed.'],
            ],
        ],
    ],
    'wasserstoffflaschen' => [
        'icon' => 'H₂', 'categories' => ['hydrogen-bottles'],
        'de' => [
            'name' => 'Wasserstoffflaschen', 'short' => 'Mobile Geräte für H₂-Wasser',
            'title' => 'Wasserstoffflaschen vergleichen: ppb, Preis, Akku | WASSER.MARKET',
            'description' => 'Hydrogen-Wasserflaschen im Vergleich: H₂-Konzentration in ppb, Volumen, SPE/PEM-Technik, Akku und Preis. Mit Hinweisen zu Messwerten und Grenzen.',
            'h1' => 'Wasserstoffflaschen im Vergleich',
            'lead' => 'Tragbare Geräte, die molekularen Wasserstoff per Elektrolyse in Trinkwasser lösen: Konzentration, Volumen und Preis im Überblick.',
            'intro' => [
                'Eine Wasserstoffflasche erzeugt per Elektrolyse molekularen Wasserstoff (H₂) und löst ihn im Wasser. Geräte mit SPE/PEM-Membran leiten Sauerstoff und Nebenprodukte getrennt ab.',
                'Die Flaschen filtern das Wasser nicht. Verwenden Sie Trinkwasser nach den Vorgaben des Herstellers. Gesundheitliche Wirkungen von Wasserstoffwasser sind wissenschaftlich nicht ausreichend belegt.',
            ],
            'checks' => [
                ['H₂-Konzentration', '1.000 ppb entsprechen etwa 1 ppm oder 1 mg/l. Werte über etwa 1,6 mg/l sind bei normalem Druck nicht stabil gelöst und setzen Druck in der Flasche voraus.'],
                ['Messnachweis', 'Bevorzugen Sie Geräte mit Laborbericht, der Methode, Laufzeit und Wassermenge nennt.'],
                ['Akku und Programm', 'Vergleichen Sie Laufzeit pro Programm und Zahl der Zyklen pro Ladung.'],
                ['Material und Reinigung', 'Achten Sie auf eine Reinigungsanleitung und auf Angaben zu den Materialien, die das Wasser berühren.'],
            ],
            'faq' => [
                ['Wie lange bleibt der Wasserstoff im Wasser?', 'Er entweicht schnell, besonders aus offenen Gefäßen. Deshalb wird das Wasser meist direkt nach dem Programm getrunken.'],
                ['Kann ich destilliertes Wasser verwenden?', 'Das hängt vom Gerät ab. Manche Geräte brauchen Mineralien im Wasser, andere arbeiten auch mit Osmosewasser.'],
                ['Was bedeuten ppb-Angaben?', 'Sie nennen die Menge gelösten Wasserstoffs. Vergleichbar sind sie nur bei gleicher Laufzeit und Wassermenge.'],
            ],
        ],
        'en' => [
            'name' => 'Hydrogen bottles', 'short' => 'Portable devices for H₂ water',
            'title' => 'Compare hydrogen water bottles: ppb, price, battery | WASSER.MARKET',
            'description' => 'Hydrogen water bottles compared: H₂ concentration in ppb, volume, SPE/PEM technology, battery and price, with notes on measurements and limits.',
            'h1' => 'Hydrogen water bottles compared',
            'lead' => 'Portable devices that dissolve molecular hydrogen in drinking water by electrolysis: concentration, volume and price at a glance.',
            'intro' => [
                'A hydrogen bottle produces molecular hydrogen (H₂) by electrolysis and dissolves it in the water. Devices with an SPE/PEM membrane discharge oxygen and by-products separately.',
                'The bottles do not filter the water. Use drinking water as the manufacturer describes. Health effects of hydrogen water are not sufficiently proven by science.',
            ],
            'checks' => [
                ['H₂ concentration', '1,000 ppb is about 1 ppm or 1 mg/l. Values above about 1.6 mg/l are not stable at normal pressure and require pressure inside the bottle.'],
                ['Proof', 'Prefer devices with a laboratory report that names method, running time and amount of water.'],
                ['Battery and programme', 'Compare the time per programme and the number of cycles per charge.'],
                ['Material and cleaning', 'Look for cleaning instructions and information on the materials in contact with water.'],
            ],
            'faq' => [
                ['How long does the hydrogen stay in the water?', 'It escapes quickly, especially from open containers. The water is therefore usually drunk right after the programme.'],
                ['Can I use distilled water?', 'It depends on the device. Some need minerals in the water, others also work with osmosis water.'],
                ['What do ppb values mean?', 'They state the amount of dissolved hydrogen. They are only comparable at the same running time and amount of water.'],
            ],
        ],
    ],
    'wasserionisierer' => [
        'icon' => '±', 'categories' => ['water-ionizers'],
        'de' => [
            'name' => 'Wasserionisierer', 'short' => 'Basisches Wasser per Elektrolyse',
            'title' => 'Wasserionisierer vergleichen: Modelle und Preise | WASSER.MARKET',
            'description' => 'Wasserionisierer im Vergleich: Geräte für basisches Wasser per Elektrolyse mit Preisen, Elektroden und pH-Stufen, dazu eine sachliche Einordnung.',
            'h1' => 'Wasserionisierer im Vergleich',
            'lead' => 'Geräte, die Leitungswasser per Elektrolyse in basisches und saures Wasser trennen: Technik, Preise und eine sachliche Einordnung.',
            'intro' => [
                'Ein Wasserionisierer leitet Strom durch das Wasser und trennt es über eine Membran in einen basischen und einen sauren Teil. Dabei entsteht auch gelöster Wasserstoff.',
                'Das Ergebnis hängt stark vom Mineralgehalt Ihres Leitungswassers ab. Versprechen zu gesundheitlichen Wirkungen sollten Sie kritisch prüfen, denn sie sind wissenschaftlich nicht ausreichend belegt.',
            ],
            'checks' => [
                ['Vorfilter', 'Ionisieren ersetzt keine Filtration. Prüfen Sie, welcher Filter eingebaut ist und was er nachweislich reduziert.'],
                ['Elektroden', 'Verbreitet sind platinbeschichtete Titanplatten. Anzahl und Fläche beeinflussen die Leistung.'],
                ['Entkalkung', 'Bei hartem Wasser setzen sich die Elektroden zu. Eine automatische Reinigung verlängert die Lebensdauer.'],
                ['Abwasser', 'Der saure Teil läuft beim Zapfen mit ab. Fragen Sie nach dem Verhältnis.'],
            ],
            'faq' => [
                ['Welchen pH-Wert hat das Wasser?', 'Viele Geräte bieten mehrere Stufen. In Deutschland liegt der zulässige Bereich für Trinkwasser bei pH 6,5 bis 9,5.'],
                ['Funktioniert ein Ionisierer mit Osmosewasser?', 'Kaum, weil die nötigen Mineralien fehlen. Eine Remineralisierung davor kann helfen.'],
                ['Ist ein Ionisierer dasselbe wie ein Wasserstoffgenerator?', 'Nein. Ein Wasserstoffgenerator mit SPE/PEM-Membran reichert H₂ an und verändert den pH-Wert dabei kaum.'],
            ],
        ],
        'en' => [
            'name' => 'Water ionizers', 'short' => 'Alkaline water by electrolysis',
            'title' => 'Compare water ionizers: models and prices | WASSER.MARKET',
            'description' => 'Water ionizers compared: devices for alkaline water by electrolysis with prices, electrodes and pH steps, plus a factual assessment.',
            'h1' => 'Water ionizers compared',
            'lead' => 'Devices that split tap water into alkaline and acidic water by electrolysis: technology, prices and a factual assessment.',
            'intro' => [
                'A water ionizer passes current through the water and separates it into an alkaline and an acidic part across a membrane. Dissolved hydrogen is produced as well.',
                'The result depends strongly on the minerals in your tap water. Treat promises about health effects critically, because they are not sufficiently proven by science.',
            ],
            'checks' => [
                ['Pre-filter', 'Ionizing does not replace filtration. Check which filter is built in and what it is proven to reduce.'],
                ['Electrodes', 'Platinum-coated titanium plates are common. Number and area influence the performance.'],
                ['Descaling', 'With hard water the electrodes scale up. Automatic cleaning extends their life.'],
                ['Waste water', 'The acidic part drains while you draw water. Ask for the ratio.'],
            ],
            'faq' => [
                ['What pH does the water have?', 'Many devices offer several steps. In Germany the permitted range for drinking water is pH 6.5 to 9.5.'],
                ['Does an ionizer work with osmosis water?', 'Hardly, because the necessary minerals are missing. Remineralisation in front can help.'],
                ['Is an ionizer the same as a hydrogen generator?', 'No. A hydrogen generator with an SPE/PEM membrane adds H₂ and hardly changes the pH.'],
            ],
        ],
    ],
];
