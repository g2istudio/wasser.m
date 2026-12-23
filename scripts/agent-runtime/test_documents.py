import unittest

from extractor.documents import belongs_to, collect_documents, document_facts, find_documents

PAGE = """<html><body><header><a href="/agb.pdf">Handbuch Partner</a></header><main>
<a href="/files/osmo500_brochure.pdf">Brochure</a>
<div class="row"><span>Scheda tecnica Osmo 500</span><a href="/dl/12345.pdf"><img src="i.svg"></a></div>
<a href="/files/AGB_2024.pdf">AGB</a> <a href="/files/gesamtkatalog.pdf">Katalog 2024</a>
<a href="/files/mode-emploi.pdf?v=1">Mode d'emploi</a> <a href="/files/mode-emploi.pdf?v=2">Download</a>
<a href="/files/irgendwas.pdf">Download</a>
<div class="related-products"><a href="/files/other_datenblatt.pdf">Datenblatt</a></div>
<script>var tabs={"a":"https:\\/\\/cdn.example.com\\/osmo-500-manual.pdf","b":"https:\\/\\/cdn.example.com\\/x9-manual.pdf"}</script>
</main><footer><a href="/files/datenblatt-firma.pdf">Datenblatt</a></footer></body></html>"""


class FindDocumentsTest(unittest.TestCase):
    def test_finds_device_papers_in_several_languages_and_skips_legal_ones(self):
        found = find_documents(PAGE, "https://example.com/osmo-500", "Osmo 500")
        self.assertEqual(
            [(d["type"], d["url"].rsplit("/", 1)[1]) for d in found],
            [("datasheet", "12345.pdf"), ("brochure", "osmo500_brochure.pdf"), ("manual", "osmo-500-manual.pdf"),
             ("manual", "mode-emploi.pdf?v=1")])

    def test_model_match_needs_every_number(self):
        self.assertTrue(belongs_to("PX500-A", "Manual PX 500 A"))
        self.assertTrue(belongs_to("Osmo 500", "Anlagen Osmo, Typ 500"))
        self.assertFalse(belongs_to("Osmo 500", "Osmo 300 und Osmo 5000"))
        self.assertTrue(belongs_to("X8 Tankloser Untertisch Filter 800 GPD mit F3", "WD-X8 User Manual"))
        self.assertFalse(belongs_to("FilmTec BW30 PRO-400", "BW30 PRO-365 Element"))
        self.assertFalse(belongs_to("Reverse osmosis Fatro® Duo", "Reverse osmosis Fatro® Plus 1 to 8"))
        self.assertTrue(belongs_to("Reverse osmosis Fatro® Duo", "Datenblatt Fatro Duo"))
        self.assertTrue(belongs_to("Libertos à eau osmosée", "MANUEL-LIBERTOS.pdf"))
        self.assertFalse(belongs_to("Home Water Connect", "Vi Mini mode d'emploi connect, home"))
        self.assertFalse(belongs_to("3-Stufen Umkehrosmoseanlage", "TITANSORB 3 mm, Stufen"))
        self.assertFalse(belongs_to("Wasserfilter", "Wasserfilter Anleitung"))


class DocumentFactsTest(unittest.TestCase):
    def values(self, text):
        return {field: value for field, (value, _) in document_facts(text).items()}

    def test_german_data_sheet(self):
        facts = self.values("""Betriebsdruck: 2 - 8 bar
Wassertemperatur 5–38 °C
Durchfluss 1,9 l/min
Abmessungen (B x H x T): 200 x 400 x 450 mm
Verpackung Abmessungen 300 x 500 x 550 mm
Gewicht 12,5 kg
Nennleistung 90 W
Spannung 220-240 V / 50 Hz
Der Vorfilter muss alle 6 Monate gewechselt werden.
Die Membran alle 2 Jahre wechseln
Zertifiziert nach NSF/ANSI 58""")
        self.assertEqual(facts, {
            "pressure": "2–8 bar", "water_temperature": "5–38 °C", "flow": "1,9 l/min", "dimensions": "20 × 40 × 45 cm",
            "weight": "12,5 kg", "power": "90 W", "voltage": "220–240 V", "filter_change": "6 Monate",
            "membrane_change": "24 Monate", "standards": "NSF/ANSI 58"})

    def test_french_and_italian(self):
        facts = self.values("Pression de service : 1,5 à 6 bars\nDébit : 120 l/h\nRemplacer la cartouche tous les 12 mois")
        self.assertEqual(facts, {"pressure": "1,5–6 bar", "flow": "120 l/h", "filter_change": "12 Monate"})
        facts = self.values("Portata\n2,5 l/min\nPeso 15 kg\nConforme D.M. 25/2012")
        self.assertEqual(facts, {"flow": "2,5 l/min", "weight": "15 kg", "standards": "DM 25/2012"})

    def test_a_table_of_several_models_gives_no_value(self):
        self.assertEqual(self.values("Gewicht 8 kg 10 kg 12 kg"), {})
        self.assertEqual(self.values("Gewicht 8 / 10 / 12 kg"), {})
        self.assertEqual(self.values("Gewicht 8 kg\nModell B\nGewicht 10 kg"), {})
        self.assertEqual(self.values("Durchfluss\n1,9 l/min\n2,5 l/min"), {})


    def test_lines_that_misled_the_first_dry_run(self):
        for text in ("Operate at temperatures of 0°C or below.", "Maximum productivity (at a water temperature of +25 °C)",
                     "* Sur base dureté d'entrée 35°f / sortie 7°f", "Alimentation électrique transfo 230/12V",
                     "Wire the supplied 110V or 220 volt cord", "Leistung 800GPD RO-Membran (optional auch in 1100 GPD)",
                     "*System accessory is not NSF/ANSI 42 certified.", "garantía legal de 2 años",
                     "Zertifizierungsstatus Filtermedium NSF/ANSI/CAN 61", "3/8 ″CONNECTION OPTION 2:",
                     "Gewährleistung von 2 Jahren. Garantie", "Stromanschluss über Schraub-Adapter 3/4\" Anschluss",
                     "Kartuschentyp: Keimfilter | Material: Membran (Porengröße 0,1 µm)",
                     "Für einen guten Durchfluss sollte der Druck 2 - 3 bar betragen", "TÜV SÜD certifies", "Shipping Weight lb (kg) 95 (43)", "wettelijke garantie van 2 jaar",
                     "Gewicht (trocken/nass) kg 0,9/1,5", "Pressure cartridge must be changed every 1-3 months if dirty",
                     "Der Betriebsdruck des Boilers muss mindestens 4 bar betragen", "size of S bracket is 40x50x10 mm",
                     "2,000–8,000 GPD HF5 Membrane 6,000 GPD - 3 membranes", "Aktuelle Durchflussrate, z. B. 1.00 m³/h",
                     "1x GEKA Hahnstecker (DVGW) zugelassen", "soportar el peso de más de 300 kg/m2", "remplir un réservoir plein de 10 litres"):
            self.assertEqual(self.values(text), {}, text)
        for text, facts in {
            "Check the water pressure is between 14.5 psi and 87 psi.": {"pressure": "14,5–87 psi"},
            "Arbeitsdruck Minimum 1,4 bar (20psi) bis Maximum 5,5 bar (80 psi)": {"pressure": "1,4–5,5 bar"},
            "Temperatur Minimum 4 °C (39 °F) bis Maximum 38 °C (100 °F)": {"water_temperature": "4–38 °C"},
            "Operating temperatures: Maximum 38 ºC (100.4 ºF) Minimum 5 ºC (41 ºF)": {"water_temperature": "5–38 °C"},
            "The flow rate is usually .5 gpm": {"flow": "0,5 gpm"},
            "Presión 3 bar min. – 5 bar máx.": {"pressure": "3–5 bar"},
            "Tension 100 à 240 V": {"voltage": "100–240 V"},
            "Spannung 230 – 110V": {"voltage": "110–230 V"},
            "Pression 2,7 bars mini": {"pressure": "min. 2,7 bar"},
            "Changer la membrane tous les 4/5 ans": {"membrane_change": "48–60 Monate"},
            "tested according to NSF/ANSI 42&58 for": {"standards": "NSF/ANSI 42, NSF/ANSI 58"},
            "Pression min 2,5 bar – max 7 bar": {"pressure": "2,5–7 bar"},
        }.items():
            self.assertEqual(self.values(text), facts, text)


class CollectDocumentsTest(unittest.TestCase):
    def test_facts_only_from_documents_naming_the_model_and_no_contradictions(self):
        texts = {"12345": "Osmo 500 Peso 9 kg\nPressione 2-6 bar", "osmo500_brochure": "Weight 10 kg",
                 "mode-emploi": "Poids 30 kg"}
        def reader(url):
            for key, text in texts.items():
                if key in url:
                    return {"text": text, "pages": 1}
            return None
        found = collect_documents(PAGE, "https://example.com/osmo-500", "Osmo 500", reader=reader)
        self.assertEqual([d["title"] for d in found], ["Scheda tecnica Osmo 500", "Brochure"])
        self.assertEqual([[f["field"] for f in d["facts"]] for d in found], [["pressure"], []])

    def test_papers_of_another_model_are_not_linked(self):
        page = '<main><a href="/m/G5P700A_manual.pdf">User manual</a><a href="/m/vi-mini.pdf">Mode d\'emploi</a></main>'
        texts = {"G5P700A": "", "vi-mini": "Adoucisseur Vi Mini. " * 40}
        reader = lambda url: {"text": next(t for k, t in texts.items() if k in url), "pages": 3}
        self.assertEqual(collect_documents(page, "https://example.com/x", "RG17", reader=reader), [])
        found = collect_documents(page, "https://example.com/x", "Durlem Vi Mini", "Durlem", reader=reader)
        self.assertEqual([d["url"][-11:] for d in found], ["vi-mini.pdf"])

    def test_the_paper_of_a_filter_medium_is_left_out_but_the_system_sheet_stays(self):
        page = '<main><a href="/a.pdf">Datenblatt A</a><a href="/b.pdf">Datenblatt B</a></main>'
        texts = {"a.pdf": "TITANSORB Datenblatt Filtermedium für Klar2O", "b.pdf": "Klar2O Datenblatt Filtersystem, enthaltene Filtermedien"}
        reader = lambda url: {"text": texts[url[-5:]], "pages": 1}
        self.assertEqual([d["url"][-5:] for d in collect_documents(page, "https://example.com/x", "Klar2O", reader=reader)], ["b.pdf"])

    def test_unit_before_the_value_and_lines_about_something_else(self):
        facts = {k: v for k, (v, _) in document_facts("Pressione operativa bar 1,4 - 8,6\nTemperatura operativa °C 4 - 49\n"
                 "Capacità del tino sale kg 65 110\nPressure drop 15 psi\nRaumtemperatur 15 bis 35 °C\nPeso kg 20 34").items()}
        self.assertEqual(facts, {"pressure": "1,4–8,6 bar", "water_temperature": "4–49 °C"})


if __name__ == "__main__":
    unittest.main()
