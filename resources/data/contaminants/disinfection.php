<?php

/* Disinfectants and their by-products. Format: see App\Support\Contaminants. */
return [
    'chlor' => [
        'symbol' => 'Cl₂', 'methods' => 'nsnnnp', 'devices' => ['key' => 'chlorine'], 'link' => 'trinkwasserfilter', 'filter' => 'chlorine', 'sources' => ['p20', 'phosphat-liste', 'who-chlorine'],
        'limits' => [['max', '0.3', 'mg/l', 'note' => ['freies Chlor nach der Aufbereitung', 'free chlorine after treatment']], ['who', '5', 'mg/l']], 'related' => ['trihalogenmethane', 'geschmack-geruch', 'bakterien'],
        'de' => [
            'name' => 'Chlor', 'short' => 'Tötet Keime, stört Geruch und Geschmack',
            'lead' => 'Chlor hält Leitungswasser keimarm, riecht aber nach Schwimmbad. Wie viel erlaubt ist und warum Aktivkohle so gut dagegen hilft.',
            'source' => 'Chlor wird dem Wasser zugegeben, um Keime abzutöten. In Deutschland kommen viele Wasserwerke ohne dauerhafte Chlorung aus. Nach Bauarbeiten, Rohrbrüchen oder Hochwasser wird oft vorübergehend gechlort, im Ausland dagegen häufig ständig.',
            'health' => 'Die erlaubte Menge gilt als unbedenklich und schützt vor Krankheitserregern. Empfindliche Haut und Augen können beim Duschen gereizt reagieren. Chlor kann mit organischen Stoffen Nebenprodukte bilden, die Trihalogenmethane.',
            'filter' => 'Aktivkohle entfernt freies Chlor sehr zuverlässig, ob in der Kanne, am Hahn oder im Duschfilter. Umkehrosmoseanlagen haben dafür eine Kohlestufe vor der Membran, weil Chlor die Membran angreift.',
            'act' => 'Eine Karaffe Wasser verliert den Chlorgeruch, wenn sie einige Stunden offen im Kühlschrank steht. Hinter einem Kohlefilter fehlt dem Wasser der Schutz des Chlors, darum sollten Sie gefiltertes Wasser bald verbrauchen.',
            'faq' => [['Warum riecht mein Wasser plötzlich nach Chlor?', 'Meist desinfiziert der Versorger vorübergehend das Netz. Er informiert darüber auf seiner Website oder am Telefon.'], ['Hilft ein Duschfilter gegen Chlor?', 'Ja, wenn er Aktivkohle, KDF oder Kalziumsulfit enthält und regelmäßig gewechselt wird. Bei ungechlortem Wasser bringt er in dieser Hinsicht nichts.']],
        ],
        'en' => [
            'name' => 'Chlorine', 'short' => 'Kills germs, spoils smell and taste',
            'lead' => 'Chlorine keeps tap water low in germs but smells like a swimming pool. How much is allowed and why activated carbon works so well.',
            'source' => 'Chlorine is added to water to kill germs. Many German waterworks manage without constant chlorination. After construction work, burst pipes or floods water is often chlorinated for a while, in other countries often all the time.',
            'health' => 'The permitted amount is considered harmless and protects against pathogens. Sensitive skin and eyes can react when showering. Chlorine can form by-products with organic matter, the trihalomethanes.',
            'filter' => 'Activated carbon removes free chlorine very reliably, whether in a jug, at the tap or in a shower filter. Reverse osmosis systems have a carbon stage before the membrane for this, because chlorine attacks the membrane.',
            'act' => 'A jug of water loses the smell of chlorine when it stands open in the fridge for a few hours. After a carbon filter the water lacks the protection of chlorine, so use filtered water soon.',
            'faq' => [['Why does my water suddenly smell of chlorine?', 'Usually the supplier is disinfecting the network for a while. It gives information on its website or by phone.'], ['Does a shower filter help against chlorine?', 'Yes, if it contains activated carbon, KDF or calcium sulfite and is replaced regularly. With water that is not chlorinated it brings nothing in this respect.']],
        ],
    ],
    'trihalogenmethane' => [
        'symbol' => 'THM', 'methods' => 'psnnnp', 'devices' => ['tech' => ['carbon']], 'sources' => ['anlage2', 'epa-guide'],
        'limits' => [['law', '0.050', 'mg/l', 'note' => ['Summe von vier Stoffen', 'sum of four substances']]], 'related' => ['chlor', 'bromat', 'loesungsmittel'],
        'de' => [
            'name' => 'Trihalogenmethane', 'title' => 'Trihalogenmethane (THM) im Wasser: Grenzwert & Filter', 'short' => 'Nebenprodukte der Chlorung, etwa Chloroform',
            'lead' => 'Trihalogenmethane wie Chloroform entstehen, wenn Chlor auf organische Reste trifft. Grenzwert, Risiko und wirksame Filter.',
            'source' => 'Trifft Chlor auf natürliche organische Stoffe, etwa aus Laub oder Algen, entstehen Trihalogenmethane, kurz THM. Der bekannteste Vertreter ist Chloroform. In Wasser ohne Chlorung kommen sie praktisch nicht vor.',
            'health' => 'Chloroform kann in hohen Mengen Leber und Nieren schädigen. Einige THM stehen im Verdacht, bei langer Aufnahme Krebs auszulösen. Trotzdem gilt: Die Desinfektion darf deswegen nie ausfallen, denn Keime wären das größere Risiko.',
            'filter' => 'Aktivkohle bindet THM gut, solange sie frisch ist. Umkehrosmose allein hält die kleinen Moleküle nur teilweise zurück, in der Praxis übernimmt die Kohlestufe der Anlage diese Aufgabe.',
            'act' => 'Halten Sie die Wechselfristen der Kohlekartusche genau ein, denn THM brechen früher durch als Chlorgeruch. Lüften Sie beim Duschen, weil THM leicht aus warmem Wasser entweichen.',
            'faq' => [['Treibt Abkochen THM aus?', 'Zum Teil, denn sie sind flüchtig. Dafür muss das Wasser sprudelnd kochen und der Raum gelüftet sein. Bequemer und sicherer ist ein Kohlefilter.']],
        ],
        'en' => [
            'name' => 'Trihalomethanes', 'title' => 'Trihalomethanes (THM) in water: limit and filters', 'short' => 'By-products of chlorination, such as chloroform',
            'lead' => 'Trihalomethanes such as chloroform form when chlorine meets organic residues. The limit, the risk and filters that work.',
            'source' => 'When chlorine meets natural organic matter, for example from leaves or algae, trihalomethanes form, THM for short. The best known is chloroform. In water without chlorination they practically do not occur.',
            'health' => 'High amounts of chloroform can damage the liver and kidneys. Some THM are suspected of causing cancer with long-term intake. Even so, disinfection must never be skipped because of them, since germs would be the greater risk.',
            'filter' => 'Activated carbon binds THM well as long as it is fresh. Reverse osmosis alone holds these small molecules back only in part, in practice the carbon stage of the system does this job.',
            'act' => 'Keep strictly to the replacement intervals of the carbon cartridge, because THM break through earlier than the smell of chlorine. Air the room when showering, since THM easily escape from warm water.',
            'faq' => [['Does boiling drive out THM?', 'In part, because they are volatile. The water has to boil vigorously and the room must be aired. A carbon filter is easier and safer.']],
        ],
    ],
    'bromat' => [
        'symbol' => 'BrO₃', 'methods' => 'spnnnn', 'devices' => ['tech' => ['ro']], 'sources' => ['anlage2'],
        'limits' => [['law', '0.010', 'mg/l']], 'related' => ['trihalogenmethane', 'chlor', 'chlorid'],
        'de' => [
            'name' => 'Bromat', 'short' => 'Entsteht bei der Ozonung von bromidhaltigem Wasser',
            'lead' => 'Bromat entsteht, wenn Wasser mit Bromid ozoniert wird. Warum das auch Geräte im Haushalt betrifft, welcher Wert gilt und was hilft.',
            'source' => 'Viele Wässer enthalten etwas Bromid. Wird mit Ozon desinfiziert, kann daraus Bromat werden. Auch elektrolytische Desinfektionsanlagen und ältere Chlorbleichlauge können Bromat eintragen.',
            'health' => 'Bromat hat im Tierversuch Krebs ausgelöst und wird deshalb streng begrenzt. Der Grenzwert orientiert sich auch daran, was sich zuverlässig messen lässt.',
            'filter' => 'Umkehrosmose hält Bromat gut zurück. Frische Aktivkohle kann einen Teil umwandeln, die Wirkung lässt aber schnell nach. Enthärter und UV-Lampen im Haushalt wirken nicht.',
            'act' => 'Setzen Sie Ozongeräte für Trinkwasser nur ein, wenn der Hersteller Angaben zu Bromat macht. Wasserwerke steuern ihre Ozonung so, dass der Grenzwert eingehalten wird.',
            'faq' => [['Ist ozoniertes Mineralwasser betroffen?', 'Auch dort gilt ein Höchstwert für Bromat, und die Behandlung mit ozonangereicherter Luft muss auf dem Etikett stehen.']],
        ],
        'en' => [
            'name' => 'Bromate', 'short' => 'Forms when water containing bromide is ozonated',
            'lead' => 'Bromate forms when water containing bromide is treated with ozone. Why this also concerns household devices, which value applies and what helps.',
            'source' => 'Many waters contain some bromide. When ozone is used for disinfection, it can turn into bromate. Electrolytic disinfection units and old chlorine bleach can add bromate too.',
            'health' => 'Bromate has caused cancer in animal tests and is therefore strictly limited. The limit also reflects what can be measured reliably.',
            'filter' => 'Reverse osmosis holds bromate back well. Fresh activated carbon can convert part of it, but the effect fades quickly. Softeners and household UV lamps have no effect.',
            'act' => 'Only use ozone devices for drinking water if the manufacturer gives information on bromate. Waterworks control their ozonation so that the limit is met.',
            'faq' => [['Does this affect ozonated mineral water?', 'A maximum for bromate applies there as well, and treatment with ozone-enriched air has to be stated on the label.']],
        ],
    ],
];
