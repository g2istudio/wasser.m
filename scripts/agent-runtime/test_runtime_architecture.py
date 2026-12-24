import tempfile
import unittest
from pathlib import Path

from database.repository import ProductRepository, canonical_product_id, canonicalize_url
from crawler.page_collector import PageSnapshot
from crawler.worker import _has_source_conflict, _semantic_fragments_available
from extractor.commerce_parser import extract_commerce_product
from extractor.publication import assess_publication
from extractor.taxonomy import minimum_publishable_fields
from extractor.validation import _evidence_in_text
from models.product import Evidence, ProductValue, UnmappedAttribute, WaterFilterProduct
from provenance import persist_product_facts
from runtime_control import BudgetExceeded, Budgets, RuntimeMeter, calculated_confidence
from semantic_resolution import minimal_fragments
from sources.wasser_market_api import WasserMarketApiClient


class RuntimeArchitectureTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory(ignore_cleanup_errors=True)
        self.repository = ProductRepository(Path(self.temp.name) / "agent.db")

    def tearDown(self):
        self.temp.cleanup()

    def test_canonical_identity_normalizes_model_spelling(self):
        ids = {
            canonical_product_id("Waterdrop", "G3P800"),
            canonical_product_id("Waterdrop", "G3 P800"),
            canonical_product_id("Waterdrop", "G3-P800"),
        }
        self.assertEqual(ids, {"waterdrop:g3p800"})
        self.assertNotEqual(
            canonical_product_id("Waterdrop", "G3P800", "EU 220V"),
            canonical_product_id("Waterdrop", "G3P800", "US 110V"),
        )
        self.assertEqual(canonical_product_id("Grünbeck", "X 1"), "grunbeck:x1")

    def test_conflict_detection_checks_values_instead_of_schema_literals(self):
        product = WaterFilterProduct()
        self.assertFalse(_has_source_conflict(product.model_dump(mode="json")))
        product.system.technology.verification_status = "conflicting_sources"
        self.assertTrue(_has_source_conflict(product.model_dump(mode="json")))

    def test_semantic_fallback_requires_relevant_fragments(self):
        issues = ["system.installation_type", "unmapped attribute: overall rating"]
        self.assertFalse(_semantic_fragments_available("Buy now. Five stars.", "Carafe", issues))
        self.assertTrue(_semantic_fragments_available("Model Carafe uses a 4-stage RO membrane.", "Carafe", issues))

    def test_url_and_snapshot_deduplication(self):
        self.assertEqual(
            canonicalize_url("https://www.example.com/product/?utm_source=x&a=1"),
            "https://example.com/product?a=1",
        )
        first, created = self.repository.save_snapshot("https://example.com/product", "same")
        second, repeated = self.repository.save_snapshot("https://www.example.com/product/", "same")
        self.assertTrue(created)
        self.assertFalse(repeated)
        self.assertEqual(first, second)

    def test_budget_stops_without_losing_job(self):
        budgets = Budgets(max_brave_queries=1)
        job = self.repository.start_job("test", {}, budgets.to_dict())
        meter = RuntimeMeter(self.repository, job, budgets)
        meter.consume("brave", "queries")
        with self.assertRaises(BudgetExceeded):
            meter.consume("brave", "queries")
        self.assertEqual(self.repository.usage_totals(job)[0]["amount"], 1)

    def test_facts_and_unmapped_attributes_keep_evidence(self):
        product = WaterFilterProduct()
        product.identity.brand = ProductValue(
            value="Example",
            evidence=[Evidence(source_url="https://example.com/p", original_text="Brand: Example",
                               verification_status="official_specification")],
        )
        product.unmapped_attributes.append(UnmappedAttribute(
            original_name="Electropositive media",
            value="enabled",
            source_url="https://example.com/p",
            evidence="Electropositive media: enabled",
            extraction_method="html",
            confidence=0.9,
        ))
        product_id = self.repository.upsert_canonical_product("Example", "X1")
        self.assertEqual(persist_product_facts(self.repository, product_id, product), 1)
        with self.repository._connect() as connection:
            fact = connection.execute("SELECT evidence FROM facts").fetchone()
            unknown = connection.execute("SELECT original_name FROM unmapped_attributes").fetchone()
        self.assertEqual(fact["evidence"], "Brand: Example")
        self.assertEqual(unknown["original_name"], "Electropositive media")

    def test_confidence_is_deterministic_and_penalizes_conflict(self):
        clean = calculated_confidence(source_type="manufacturer_page", exact_model_match=True,
                                      verbatim_evidence=True, conflicting=False, extraction_method="html")
        conflict = calculated_confidence(source_type="manufacturer_page", exact_model_match=True,
                                         verbatim_evidence=True, conflicting=True, extraction_method="gemini")
        self.assertGreater(clean, conflict)

    def test_semantic_context_is_small_and_relevant(self):
        text = "noise\n" * 10000 + "G3P800 pure water flow 2.1 L/min\nDimensions 45 x 15 x 40 cm"
        selected = minimal_fragments(text, "G3P800", ["flow rate"], max_chars=500)
        self.assertLessEqual(len(selected), 500)
        self.assertIn("2.1 L/min", selected)

    def test_unknown_specification_is_preserved(self):
        html = """<html><head><title>Example X1 water filter</title>
        <script type="application/ld+json">{"@type":"Product","name":"Example X1","image":"https://example.com/x1.jpg"}</script>
        </head><body><h1>Example X1</h1><dl>
        <dt>Electropositive media</dt><dd>Enabled</dd>
        <dt>Dimensions</dt><dd>10 x 20 x 30 cm</dd>
        </dl></body></html>"""
        snapshot = PageSnapshot(url="https://example.com/x1", title="Example X1 water filter",
                                visible_text="Example X1 Electropositive media Enabled Dimensions 10 x 20 x 30 cm",
                                raw_content=html)
        product, _, _ = extract_commerce_product(snapshot.url, "Example", "X1", snapshot=snapshot)
        self.assertEqual(product.unmapped_attributes[0].original_name, "electropositive media")
        self.assertEqual(product.unmapped_attributes[0].value, "Enabled")

    def test_protected_api_signature_is_repeatable(self):
        client = WasserMarketApiClient("https://wasser.market/api", "key", "secret")
        first = client.signed_headers(b"{}", "example:x1:2", timestamp="1", nonce="n")
        second = client.signed_headers(b"{}", "example:x1:2", timestamp="1", nonce="n")
        self.assertEqual(first["X-Wasser-Signature"], second["X-Wasser-Signature"])
        self.assertEqual(first["Idempotency-Key"], "example:x1:2")

    def test_missing_characteristics_do_not_block_publication(self):
        product = WaterFilterProduct()
        product.identity.brand.value = "Example"
        product.identity.model.value = "RO100"
        product.identity.product_name.value = "Example RO100 reverse osmosis system"
        product.system.technology.value = "Reverse Osmosis"
        product.image.url = "https://example.com/ro100.jpg"
        product.images = [product.image]
        product.sources.manufacturer_url = "https://example.com/ro100"
        assessment = assess_publication(product)
        self.assertTrue(assessment.ready)
        self.assertIn("system.installation_type", assessment.missing)
        self.assertIn("filtration.advertised_stage_count", assessment.missing)

    def test_new_water_treatment_profiles_are_publishable_with_missing_specs(self):
        product = WaterFilterProduct()
        product.identity.brand.value = "BWT"
        product.identity.model.value = "Perla"
        product.identity.product_name.value = "BWT Perla"
        product.system.technology.value = "Ion Exchange Water Softening"
        product.sources.manufacturer_url = "https://example.com/perla"
        product.images = [product.image.model_copy(update={"url": "https://example.com/perla.jpg", "role": "primary"})]
        assessment = assess_publication(product)
        self.assertEqual(assessment.profile, "water_softener")
        self.assertTrue(assessment.ready)
        self.assertEqual(assessment.blocking, [])

    def test_profile_rules_are_shared_configuration(self):
        self.assertEqual(minimum_publishable_fields("water_softener"), 2)
        self.assertEqual(minimum_publishable_fields("reverse_osmosis"), 4)
        self.assertEqual(minimum_publishable_fields("unknown"), 4)

    def test_evidence_matching_ignores_html_layout_whitespace(self):
        self.assertTrue(_evidence_in_text(
            "37,00 × 37,00 × 33,00 cm",
            "37,00 ×\n                  37,00 ×\n33,00 cm",
        ))


class ForeignExporterTest(unittest.TestCase):
    def test_translated_site_of_a_chinese_exporter(self):
        from companies import rule_vet, site_label
        self.assertEqual(site_label("fr.chunkewatertreatment.com"), "chunkewatertreatment")
        self.assertEqual(site_label("www.bwt.com"), "bwt")
        page = "<p>Fabricant osmose, nos produits. Guangzhou, China. Tel +86 20 1234567</p>"
        found = rule_vet("fr.chunkewatertreatment.com", "", "", page)
        self.assertEqual((found["kind"], found["country"]), ("other", "CN"))
        page = "<p>Hersteller, eigene Produktion, Umkehrosmose made in Germany, nicht aus China.</p>"
        self.assertEqual(rule_vet("wasserwerk.de", "", "", page)["kind"], "unknown")  # words without a range: by hand
        self.assertEqual(rule_vet("wasserwerk.de", "", "", page + "<button>In den Warenkorb</button>")["kind"], "manufacturer")


if __name__ == "__main__":
    unittest.main()


class SiteSourceUrlGuardTest(unittest.TestCase):
    def test_same_source_page_is_found_ignoring_www_query_and_slash(self):
        import json
        from crawler.catalog_guard import find_site_product_by_url
        from sources.wasser_market_api import content_hash
        with tempfile.TemporaryDirectory() as tmp:
            path = Path(tmp) / "products.json"
            path.write_text(json.dumps([{"id": 148, "brand": "OsmoFresh", "name": "Quella Life",
                                         "source": "https://www.osmofresh.de/products/quella-life/?v=1"}]))
            self.assertEqual(148, find_site_product_by_url("https://osmofresh.de/products/quella-life?v=2", path)["id"])
            self.assertIsNone(find_site_product_by_url("https://osmofresh.de/products/quella-pro", path))
            self.assertIsNone(find_site_product_by_url("https://osmofresh.de/", path))
        a = {"price": {"value": 5, "checked_at": "2026-01-01"}}
        self.assertEqual(content_hash(a), content_hash({"price": {"value": 5, "checked_at": "2026-02-01"}}))
        self.assertNotEqual(content_hash(a), content_hash({"price": {"value": 6, "checked_at": "2026-01-01"}}))


class DiscoveryPriorityTest(unittest.TestCase):
    def test_unknown_slugs_are_kept_and_junk_is_dropped_before_limiting(self):
        from crawler.discovery import prioritize_urls
        urls = ["https://carbonit.com/a-wasserhahn", "https://philips.de/product/760061", "https://x.de/datenschutz",
                "https://aquaphor.com/app.apk", "https://x.de/umkehrosmoseanlage-pro", "https://x.de/wasserfilter-duo"]
        self.assertEqual(["https://x.de/umkehrosmoseanlage-pro", "https://x.de/wasserfilter-duo",
                          "https://philips.de/product/760061"], prioritize_urls(urls))

    def test_brand_scoped_queue_includes_sister_domains(self):
        with tempfile.TemporaryDirectory() as tmp:
            repository = ProductRepository(Path(tmp) / "agent.db")
            repository.enqueue_urls(["https://water.viomi.com/p/1", "https://www.viomi.com/p/2",
                                     "https://walutec-germany.de/p/3", "https://other.com/viomi-review"], "seed")
            self.assertEqual(["https://water.viomi.com/p/1", "https://www.viomi.com/p/2"],
                             repository.queued_urls(domain="https://www.viomi.com"))
            self.assertEqual(["https://walutec-germany.de/p/3"], repository.queued_urls(domain="walutec.de"))


class CompanyDiscoveryHelpersTest(unittest.TestCase):
    def test_retailers_are_not_brand_candidates_and_contacts_come_from_the_page(self):
        from companies import _regex_contacts, is_non_brand_domain
        self.assertTrue(is_non_brand_domain("www.amazon.de"))
        self.assertTrue(is_non_brand_domain("idealo.de"))
        self.assertFalse(is_non_brand_domain("aquaone.example"))
        html = ('<p>Vertrieb: vertrieb@aquaone.example, Tel. <a href="tel:+49 30 1234567">030</a></p>'
                '<p>datenschutz@aquaone.example jobs@aquaone.example logo@2x.png</p>')
        found = _regex_contacts(html, "https://aquaone.example/kontakt", "aquaone.example")
        self.assertEqual(["vertrieb@aquaone.example"], [c["email"] for c in found if c.get("email")])
        self.assertEqual(["+49301234567"], [c["phone"] for c in found if c.get("phone")])

    def test_replacement_filter_offer_reads_jsonld(self):
        from crawler.accessories import filter_offer, looks_like_replacement_filter
        snapshot = PageSnapshot(
            url="https://aquaone.example/p/ersatzfilter-set-ro7", title="Ersatzfilter-Set RO 7 | AquaOne",
            visible_text="Passend für RO 7 und RO 9. Wechsel alle 12 Monate.",
            json_ld=['{"@type":"Product","name":"Ersatzfilter-Set RO 7","sku":"FS-7","offers":{"price":"49.90","priceCurrency":"EUR"}}'],
        )
        self.assertTrue(looks_like_replacement_filter(snapshot))
        offer = filter_offer(snapshot, "AquaOne")
        self.assertEqual(("Ersatzfilter-Set RO 7", "FS-7", 49.9, 12), (offer["name"], offer["model_number"], offer["price"], offer["lifetime_months"]))


class IdentityAndRegistryFixesTest(unittest.TestCase):
    def test_subdomains_of_registered_brand_domains_are_official(self):
        from crawler.official_sites import official_site_for_url
        registry = {"philips.com": {"brand": "Philips"}}
        self.assertEqual("Philips", official_site_for_url("https://usa.philips.com/p/1", registry)["brand"])
        self.assertIsNone(official_site_for_url("https://philips.com.evil.example/p", registry))

    def test_menu_words_are_not_models(self):
        from crawler.candidate_worker import _is_navigation_word
        self.assertTrue(_is_navigation_word("Start"))
        self.assertTrue(_is_navigation_word("Partner"))
        self.assertTrue(_is_navigation_word("log6"))
        self.assertFalse(_is_navigation_word("Quella Life"))
        self.assertFalse(_is_navigation_word("G5P700"))


class RuleVetTest(unittest.TestCase):
    def test_rules_tell_manufacturers_from_multi_brand_shops(self):
        from companies import rule_vet
        maker = ('<html><script type="application/ld+json">{"@type":"Product","brand":{"name":"AquaOne"}}</script>'
                 '<body>AquaOne – Hersteller von Umkehrosmoseanlagen. Entwickelt und produziert in Deutschland seit 1998.</body></html>')
        shop = ('<html><body>Wasserfilter Onlineshop. Unsere Marken: BWT, Grünbeck, Judo, Carbonit, Brita. '
                'Umkehrosmose Testsieger und Preisvergleich.</body></html>')
        known = ["BWT", "Grünbeck", "Judo", "Carbonit", "Brita", "AquaOne"]
        m = rule_vet("aquaone.example", "AquaOne Umkehrosmose", "", maker, known)
        self.assertEqual("manufacturer", m["kind"])
        self.assertGreaterEqual(m["confidence"], 0.6)
        self.assertEqual("retailer", rule_vet("wasserfilter-shop.example", "Shop", "", shop, known)["kind"])
        installer = ('<html><body>Depurtecnica: depuratore acqua a osmosi. Depurtecnica idraulico di fiducia, sopralluogo e preventivo '
                     'gratuito. Depurtecnica, i nostri lavori. Depurtecnica Depurtecnica Depurtecnica</body></html>')
        self.assertEqual("installer", rule_vet("depurtecnica.example", "", "", installer, known)["kind"])
        dealer = "<body>" + "Filtri Everpure per acqua, depuratore. Everpure originale. " * 4 + "10 € 20 € 30 € aggiungi al carrello</body>"
        self.assertEqual("retailer", rule_vet("filtriacquaitalia.example", "", "", dealer, known)["kind"])
        self.assertEqual("media", rule_vet("waterontharderkiezen.example", "", "", "<body>waterontharder waterfilter fabrikant</body>", known)["kind"])
        # the name alone, however often, is no proof of own products: held for a manual check
        only_name = "<body>" + "Hidrosalud ósmosis inversa y descalcificador. " * 11 + "</body>"
        self.assertEqual("unknown", rule_vet("hidrosalud.example", "", "", only_name, known)["kind"])
        self.assertEqual("media", rule_vet("waterverzachter-info.example", "", "", "<body>" + "waterontharder waterfilter " * 9 + "</body>", known)["kind"])
        self.assertEqual("other", rule_vet("bakery.example", "Bäckerei", "", "<body>Brot und Brötchen</body>", known)["kind"])


class CleanModelTest(unittest.TestCase):
    def test_model_names_are_cleaned(self):
        from crawler.candidate_worker import clean_model
        self.assertEqual("Hydro ECO", clean_model("The Kinetico Hydro® ECO™", "Kinetico"))
        self.assertEqual("AOS-HERO-CHR", clean_model("High-Efficiency Reverse Osmosis System (AOS-HERO-CHR)", "A.O. Smith"))
        snap = PageSnapshot(url="https://x/p", title="InterFlo", visible_text="",
                            json_ld=['{"@type":"Product","name":"A.O. Smith InterFlo QuadPro SST"}'])
        self.assertEqual("InterFlo QuadPro SST", clean_model("InterFlo", "A.O. Smith", snap))
        self.assertEqual("G5P700", clean_model("G5P700", "Waterdrop"))

    def test_brand_name_all_over_its_homepage_counts(self):
        from companies import rule_vet
        html = "<body>" + " ".join(["Grünbeck Wasseraufbereitung Enthärtungsanlage softliQ"] * 6) \
            + "".join(f'<a href="/produkte/softliq-{i}">softliQ {i}</a>' for i in range(5)) + "</body>"
        self.assertIn(rule_vet("gruenbeck.de", "", "", html, ["BWT", "Judo"])["kind"], {"brand", "manufacturer"})


class CliBudgetArgsTest(unittest.TestCase):
    def test_every_job_command_accepts_budget_arguments(self):
        import wasser_agent
        parser = wasser_agent.parser()
        for argv in (["vet-companies", "--domains", "a.example"], ["contacts", "--domain", "https://a.example"]):
            args = parser.parse_args(argv)
            self.assertTrue(hasattr(args, "max_brave_queries"))
            wasser_agent.budgets_from_args(args)


class Batch1FixesTest(unittest.TestCase):
    def test_company_and_category_words_are_not_models(self):
        from crawler.candidate_worker import _is_navigation_word, clean_model
        for bad in ("GmbH", "MADE", "Trinkwasserfilter Untertisch", "Untertisch Wasserfilter"):
            self.assertTrue(_is_navigation_word(bad), bad)
        self.assertFalse(_is_navigation_word("Untertisch Active"))
        self.assertEqual("V8 Pro", clean_model("V8%C2%AE Pro", "Viomi"))
        self.assertEqual("Active 3", clean_model("GmbH Active 3", "Alb Filter"))

    def test_generic_technology_and_weight_in_grams(self):
        from extractor.category_rules import classify_technology
        from extractor.commerce_parser import _find_quote, _lookup, _set_weight
        tech = classify_technology("https://alb.example/p/active", "Alb Filter Active Untertisch Aktivkohleblock",
                                   "Aktivkohleblock filtert Chlor", "", {}, find_quote=_find_quote, lookup=_lookup)
        self.assertEqual("Activated Carbon Filtration", tech[0])
        class Target: weight_kg = None
        t = Target()
        _set_weight(t, ("400 g", "Gewicht: 400 g"), "https://alb.example/p")
        self.assertAlmostEqual(0.4, float(t.weight_kg.value))

    def test_osmodyn_parts_and_josmose_sections(self):
        from crawler.candidate_worker import _looks_like_accessory, _looks_like_category
        for title in ("PE Rohr 1/4 Zoll 10 m", "Erneuerungsset für Osmoseanlage", "Rohrschneider", "Glas-Karaffe 1 L",
                      "Schottdurchführung 1/4", "Analyse Ihres Trinkwassers"):
            self.assertTrue(_looks_like_accessory(PageSnapshot(url="https://osmodyn.example/p", title=title, visible_text="")), title)
        self.assertFalse(_looks_like_accessory(PageSnapshot(url="https://osmodyn.example/p/umkehrosmoseanlage-rohrlos",
                                                            title="Umkehrosmoseanlage Compact 400", visible_text="")))
        for url in ("https://josmose.fr/osmoseur-design", "https://josmose.fr/brand/14-midea", "https://josmose.fr/location/osmoseur-x",
                    "https://topaqua.example/gewinnspiel/", "https://josmose.fr/produits-reconditionnes"):
            self.assertTrue(_looks_like_category(PageSnapshot(url=url, title="Josmose", visible_text="")), url)

    def test_parts_named_first_and_refill_kits(self):
        from crawler.candidate_worker import _looks_like_accessory
        look = lambda title: _looks_like_accessory(PageSnapshot(url="https://x.example/p/a", title=title, visible_text=""))
        for title in ("Kit de filtres pour osmoseur OJA 400", "Pompe booster pour osmoseur", "Électrovanne 24V", "Recharges filtrantes", "Tubing 1/4", "Filtre CTO pour Neo", "Electrovanne 24V", "Réservoir 12 L"):
            self.assertTrue(look(title), title)
        for title in ("Osmoseur avec pompe Luxis", "Filtre robinet Serenity", "Kit osmoseur Luxis 600", "Adoucisseur 20L vanne Fleck"):
            self.assertFalse(look(title), title)

    def test_hoses_and_vouchers_are_accessories(self):
        from crawler.candidate_worker import _looks_like_accessory
        for title in ("AQUASAFE Ablaufschlauch 2 m", "Geschenkgutschein 50 €"):
            self.assertTrue(_looks_like_accessory(PageSnapshot(url="https://x/p", title=title, visible_text="")), title)


class Batch1FixesRound2Test(unittest.TestCase):
    def test_carbon_filters_get_a_real_profile(self):
        from extractor.taxonomy import profile_for
        from models.product import WaterFilterProduct
        product = WaterFilterProduct()
        product.identity.product_name = ProductValue(value="Alb Filter Active Untertisch")
        product.system.technology = ProductValue(value="Activated Carbon Filtration")
        self.assertEqual("activated_carbon", profile_for(product)["name"])

    def test_hose_connection_systems_are_not_accessories(self):
        from crawler.candidate_worker import _looks_like_accessory
        system = PageSnapshot(url="https://riva.example/riva-trinkwasserfilter-multi-inkl-flexiblem-schlauchanschluss-set",
                              title="riva Trinkwasserfilter Multi inkl. flexiblem Schlauchanschluss-Set", visible_text="")
        self.assertFalse(_looks_like_accessory(system))
        self.assertTrue(_looks_like_accessory(PageSnapshot(url="https://x/p/schlauch-2m", title="Schlauch 2 m", visible_text="")))
        self.assertFalse(_looks_like_accessory(PageSnapshot(url="https://x/p/those", title="Those who filter", visible_text="")))

    def test_more_generic_names_and_escapes(self):
        from crawler.candidate_worker import _is_navigation_word, clean_model
        for bad in ("Duschfilter", "Wasserfilter Wohnmobil", "Zubehör"):
            self.assertTrue(_is_navigation_word(bad), bad)
        self.assertEqual("Zubehör", clean_model("Zubeh\\u00f6r", None))

    def test_queue_scope_ignores_hyphens(self):
        with tempfile.TemporaryDirectory() as tmp:
            repository = ProductRepository(Path(tmp) / "agent.db")
            repository.enqueue_urls(["https://shop.visionaqua.de/p/1"], "seed")
            self.assertEqual(["https://shop.visionaqua.de/p/1"], repository.queued_urls(domain="https://vision-aqua.de"))


class Batch1FixesRound3Test(unittest.TestCase):
    def test_queue_scope_for_hyphenated_domains(self):
        with tempfile.TemporaryDirectory() as tmp:
            repository = ProductRepository(Path(tmp) / "agent.db")
            repository.enqueue_urls(["https://alb-filter.com/p/1", "https://www.wm-aquatec.de/p/2", "https://h2-lourdes.com/p/3"], "seed")
            self.assertEqual(["https://alb-filter.com/p/1"], repository.queued_urls(domain="https://alb-filter.com"))
            self.assertEqual(["https://www.wm-aquatec.de/p/2"], repository.queued_urls(domain="wm-aquatec.de"))
            self.assertEqual(["https://h2-lourdes.com/p/3"], repository.queued_urls(domain="https://www.h2-lourdes.com"))

    def test_hose_and_connection_sets_for_softeners_are_accessories(self):
        from crawler.candidate_worker import _looks_like_accessory
        for title in ("NEU Abwasserschlauch Enthärtungsanlage", "Anschluss-Set 40 cm Schnellkupplung"):
            self.assertTrue(_looks_like_accessory(PageSnapshot(url="https://x/p", title=title, visible_text="")), title)
        self.assertFalse(_looks_like_accessory(PageSnapshot(url="https://x/p", title="Trinkwasserfilter inkl. Anschluss-Set", visible_text="")))


class SisterDomainTest(unittest.TestCase):
    def test_brand_shop_on_sister_domain_is_official(self):
        from crawler.official_sites import official_site_for_url
        from crawler.candidate_worker import _is_navigation_word
        registry = {"vision-aqua.de": {"brand": "VISION AQUA"}, "bwt.com": {"brand": "BWT"}}
        self.assertEqual("VISION AQUA", official_site_for_url("https://shop.visionaqua.de/p/1", registry)["brand"])
        self.assertIsNone(official_site_for_url("https://bwt-shop-fake.example/p", registry))
        self.assertTrue(_is_navigation_word("Dosierung"))


class ArticleSkipTest(unittest.TestCase):
    def test_blog_posts_are_not_products_and_body_words_do_not_set_technology(self):
        from crawler.candidate_worker import _looks_like_article
        from extractor.category_rules import classify_technology
        from extractor.commerce_parser import _find_quote, _lookup
        post = PageSnapshot(url="https://evodrop.example/blog/fluorid-im-trinkwasser", title="Fluorid im Trinkwasser",
                            visible_text="Ein Aktivkohle Filter oder Ultrafiltration hilft.",
                            json_ld=['{"@type":"BlogPosting","headline":"Fluorid im Trinkwasser"}'])
        self.assertTrue(_looks_like_article(post))
        self.assertTrue(_looks_like_article(PageSnapshot(url="https://x.example/glossar/haerte", title="Härte", visible_text="")))
        self.assertFalse(_looks_like_article(PageSnapshot(url="https://x.example/shop/ro-7", title="RO 7", visible_text="",
                                                          json_ld=['{"@type":"Product","name":"RO 7"}'])))
        self.assertIsNone(classify_technology(post.url, "Fluorid im Trinkwasser", post.visible_text, "", {},
                                              find_quote=_find_quote, lookup=_lookup))


class HtmlProductAndReviewFixesTest(unittest.TestCase):
    def test_shop_page_without_jsonld_gets_synthetic_product(self):
        import json
        from crawler.html_product import has_product_jsonld, synthesize_product_jsonld
        html = ('<html><head><meta property="og:image" content="https://shop.example/a.jpg"></head><body>'
                '<h1>Swiss Pure 500 Umkehrosmose</h1><span class="price">1.299,00 €</span>'
                '<button>In den Warenkorb</button></body></html>')
        node = json.loads(synthesize_product_jsonld(html))
        self.assertEqual("Product", node["@type"])
        self.assertEqual("Swiss Pure 500 Umkehrosmose", node["name"])
        self.assertEqual(1299.0, node["offers"]["price"])
        self.assertEqual("https://shop.example/a.jpg", node["image"])
        micro = ('<div itemscope itemtype="https://schema.org/Product"><span itemprop="name">Aqua X2</span>'
                 '<meta itemprop="price" content="499.90"><meta itemprop="priceCurrency" content="CHF"></div>')
        node = json.loads(synthesize_product_jsonld(micro))
        self.assertEqual(("Aqua X2", 499.9, "CHF"), (node["name"], node["offers"]["price"], node["offers"]["priceCurrency"]))
        self.assertIsNone(synthesize_product_jsonld("<h1>Über uns</h1><p>Wir sind ein Familienbetrieb.</p>"))
        self.assertTrue(has_product_jsonld(['{"@graph":[{"@type":"Product"}]}']))

    def test_manufacturer_page_with_data_sheet_is_a_product(self):
        import json
        from crawler.discovery import classify_snapshot
        from crawler.html_product import synthesize_product_jsonld
        rows = ("<table><tr><td>Prod.acqua a 25°C Pressione 3 bar</td><td>130l/h</td></tr><tr><td>Pompa LPM (circa)</td><td>4,2</td></tr>"
                "<tr><td>Tipo membrana</td><td>330 GPD</td></tr><tr><td>Colore</td><td>bianco</td></tr></table>")
        # two sizes of one device: the family name
        html = ("<title>Un solo stile nel Gold Evolution</title><h1>Un solo stile nel Gold Evolution e Gold Evolution pH +Plus</h1>"
                f"<h2>Dati tecnici dell’impianto Gold Evolution 130</h2>{rows}<h2>Dati tecnici dell’impianto Gold Evolution 150</h2>{rows}")
        node = json.loads(synthesize_product_jsonld(html))
        self.assertEqual(("Gold Evolution", "datasheet"), (node["name"], node["_source"]))
        page = PageSnapshot(url="https://a.example/erogatore-acqua-gold-evolution/", title="Un solo stile nel Gold Evolution",
                            visible_text="", json_ld=[json.dumps(node)])
        self.assertEqual("SYSTEM", classify_snapshot(page).value)
        # the headline carries the code when the data sheet has no name
        node = json.loads(synthesize_product_jsonld(f"<h1>Erogatore acqua domestico a osmosi inversa GoldSlim 90</h1><h2>Dati tecnici</h2>{rows}"))
        self.assertEqual("GoldSlim 90", node["name"])
        # different devices on one page, a page without a data sheet, an impurity table: no product
        self.assertIsNone(synthesize_product_jsonld(f"<h1>Gamma</h1><h2>Technische Daten Alpha 1</h2>{rows}<h2>Technische Daten Beta 2</h2>{rows}"))
        self.assertIsNone(synthesize_product_jsonld("<h1>Wasserfilter für den Keller</h1><p>Druck und Durchfluss sind wichtig.</p>"))
        self.assertIsNone(synthesize_product_jsonld("<h1>Acqua 2000</h1><table><tr><td>Batteri 99%</td><td>Piombo 93%</td></tr></table>"))

    def test_company_pages_are_not_devices(self):
        from crawler.candidate_worker import _looks_like_article, _official_page_system
        text = "Il depuratore Acqualife a osmosi inversa"
        def page(path, title, raw=""):
            return PageSnapshot(url=f"https://a.example/{path}/", title=title, visible_text=text, raw_content=raw)
        self.assertTrue(_looks_like_article(page("acqua-da-bere/bolletta", "Bolletta acqua",
                                                 '<body class="post-template-default single single-post postid-3">')))
        self.assertFalse(_looks_like_article(page("erogatore-hi-class", "Hi Class", '<body class="page-template-default page">')))
        for title in ("Assumere acqua a Barletta, cosa c'è da sapere", "Lavora con Acqualife", "Pagina Esito Referenza - Filtrazione acqua",
                      "Erogatore acqua in offerta - Filtrazione acqua", "Erogatori acqua made in italy", "- Filtrazione acqua",
                      "Roma filiale distributore dei depuratori d'acqua a osmosi inversa"):
            self.assertFalse(_official_page_system(page("x", title)), title)
        for title in ("Addolcitore anticalcare da 15 litri", "Flipper", "Fatro® Duo: Efficient reverse osmosis with a high retention rate",
                      "Rain Expert UV | Bayard", "INFINITY Vital | Osmose Wasserfilter mit spagyrischer Wasserbelebung"):
            self.assertTrue(_official_page_system(page("y", title)), title)
        # topaqua.at keeps its devices in posts directly below the domain
        self.assertFalse(_looks_like_article(page("topaqua-diamond", "TopAqua Diamond Trinkwasserfilter -", '<body class="single single-post">')))

    def test_comparison_with_osmosis_is_not_the_technology(self):
        from extractor.category_rules import classify_installation, classify_technology
        from extractor.commerce_parser import _find_quote, _lookup, _specs
        from bs4 import BeautifulSoup
        body = ("Der Untertisch-Wasserfilter nutzt Aktivkohle. Was ist der Unterschied zwischen PJURE und Umkehrosmose? "
                "Umkehrosmose holt fast alles aus dem Wasser.")
        found = classify_technology("https://p.example/untertisch", "PJURE Untertisch-Wasserfilter", body, "", {},
                                    find_quote=_find_quote, lookup=_lookup, keyword_text=body)
        self.assertNotEqual("Reverse Osmosis", found[0])
        tankless = "Diese Umkehrosmose-Anlage arbeitet ohne Tank."
        found = classify_technology("https://p.example/x", "AS5000FF", tankless, "", {}, find_quote=_find_quote, lookup=_lookup,
                                    keyword_text=tankless)
        self.assertEqual("Reverse Osmosis", found[0])
        # reviews are not data of the device, and "1-2-3" is no installation type
        soup = BeautifulSoup('<div class="jdgm-rev"><p>Wendy: refund</p></div><p>Gewicht: 2 kg</p>', "html.parser")
        self.assertEqual(["gewicht"], list(_specs(soup)))
        found = classify_installation("https://p.example/x", "Untertisch-Wasserfilter", "", {"installation": ("12)", "12)")}, [],
                                      find_quote=_find_quote, lookup=_lookup, manual_quote=lambda *a: None)
        self.assertEqual("Under-counter", found[0])

    def test_og_article_alone_is_not_an_article(self):
        from crawler.candidate_worker import _looks_like_article
        page = PageSnapshot(url="https://evodrop.example/evofilter/", title="EVOfilter", visible_text="",
                            raw_content='<meta property="og:type" content="article">',
                            json_ld=['{"@graph":[{"@type":"WebPage"}]}'])
        self.assertFalse(_looks_like_article(page))
        post = PageSnapshot(url="https://evodrop.example/antibiotika-im-wasser/", title="Antibiotika im Wasser", visible_text="",
                            raw_content='<meta property="og:type" content="article">',
                            json_ld=['{"@graph":[{"@type":"Article"},{"@type":"WebPage"}]}'])
        self.assertTrue(_looks_like_article(post))

    def test_live_page_regressions(self):
        import json
        from crawler.candidate_worker import _looks_like_accessory, clean_model
        from crawler.html_product import synthesize_product_jsonld
        from extractor.category_rules import classify_technology
        from extractor.commerce_parser import _find_quote, _lookup, _main_text
        from bs4 import BeautifulSoup
        # AQUASAFE: "Enthärtungsanlage" in the menu, "Umkehrosmose-Anlage" in the product text
        soup = BeautifulSoup('<nav><a>Enthärtungsanlage</a></nav><main><h1>AS5000FF Direktflussanlage</h1>'
                             '<p>Diese Umkehrosmose-Anlage arbeitet ohne Tank.</p></main><footer>Enthärter</footer>', "html.parser")
        found = classify_technology("https://aquasafe.example/as5000ff", "AS5000FF Direktflussanlage", soup.get_text(" "), "", {},
                                    find_quote=_find_quote, lookup=_lookup, keyword_text=_main_text(soup))
        self.assertEqual("Reverse Osmosis", found[0])
        # riva: generic JSON-LD name, real name in the title; glued brand "rivaALVA"
        snap = PageSnapshot(url="https://riva.example/duschfilter-riva-multi-slim", title="riva Multi SLIM – Duschfilter", visible_text="",
                            json_ld=['{"@type":"Product","name":"Duschfilter"}'])
        self.assertEqual("Multi SLIM", clean_model("Multi", "riva", snap))
        snap = PageSnapshot(url="https://riva.example/multi", title="riva Multi – Trinkwasserfilter Untertisch", visible_text="",
                            json_ld=['{"@type":"Product","name":"Trinkwasserfilter Untertisch"}'])
        self.assertEqual("Multi", clean_model("Multi", "riva", snap))
        snap = PageSnapshot(url="https://riva.example/mexlife-kombifilter", title="rivaALVA MEXLife Trinkwasserfilter - riva", visible_text="",
                            json_ld=['{"@type":"Product","name":"Trinkwasserfilter"}'])
        self.assertEqual("ALVA MEXLife", clean_model("ALVA", "riva", snap))
        self.assertFalse(_looks_like_accessory(PageSnapshot(
            url="https://riva.example/kalkfilter-riva-mit-schlauchanschluss-set", title="Kalkfilter riva mit Schlauchanschluss-Set", visible_text="")))
        self.assertTrue(_looks_like_accessory(PageSnapshot(url="https://x.example/schlauch-set", title="Schlauch-Set 1/4 Zoll", visible_text="")))
        # Swiss Water Systems: no h1, no microdata, og:type article, cart button, CHF price
        html = ('<head><meta property="og:type" content="article"><meta property="og:title" content="Campingfilter 12 Volt SWS-CA-12 - Swiss Water Systems">'
                '</head><body><div class="price">CHF 1\'290.00</div><button>In den Warenkorb</button></body>')
        node = json.loads(synthesize_product_jsonld(html, "https://sws.example.ch/campingfilter"))
        self.assertEqual("Campingfilter 12 Volt SWS-CA-12", node["name"])
        self.assertEqual((1290.0, "CHF"), (node["offers"]["price"], node["offers"]["priceCurrency"]))
        listing = "<title>Filter</title>" + "<button>In den Warenkorb</button>" * 12
        self.assertIsNone(synthesize_product_jsonld(listing))

    def test_related_cart_buttons_and_hyphenated_kalkfilter(self):
        from crawler.candidate_worker import _looks_like_accessory
        from crawler.html_product import synthesize_product_jsonld
        html = ('<head><meta property="og:title" content="Wasserfilter SWS-AR12 - Swiss Water Systems"></head><body>'
                '<div class="product-detail"><span>CHF 890.00</span><button>In den Warenkorb</button></div>'
                '<div class="cross-selling-slider">' + '<button>In den Warenkorb</button>' * 6 + '</div></body>')
        self.assertIsNotNone(synthesize_product_jsonld(html, "https://sws.example.ch/ar12"))
        self.assertFalse(_looks_like_accessory(PageSnapshot(
            url="https://riva.example/kalk-filter-riva-mit-schlauchanschluss-set", title="riva Kalk-Filter Schlauchanschluss-Set", visible_text="")))

    def test_valves_and_adapters_are_accessories(self):
        from crawler.candidate_worker import _looks_like_accessory
        self.assertTrue(_looks_like_accessory(PageSnapshot(url="https://riva.example/eckventil-t-stueck", title="Eckventil mit T-Stück", visible_text="")))

    def test_camping_filter_is_a_system_and_replacement_is_not(self):
        from crawler.discovery import classify_snapshot
        camp = PageSnapshot(url="https://sws.example.ch/campingfilter-12-volt-sws-ca-12", title="Campingfilter 12 Volt SWS-CA-12", visible_text="",
                            json_ld=['{"@type":"Product","name":"Campingfilter 12 Volt SWS-CA-12"}'])
        self.assertEqual("SYSTEM", classify_snapshot(camp).value)
        spare = PageSnapshot(url="https://x.example/ersatz", title="Ersatzkartusche Wasserfilter", visible_text="",
                             json_ld=['{"@type":"Product","name":"Ersatzkartusche Wasserfilter"}'])
        self.assertEqual("SKIP", classify_snapshot(spare).value)

    def test_swiss_prices_headlines_and_cleaners(self):
        from crawler.html_product import _price_number, _find_price
        from crawler.candidate_worker import _looks_like_accessory, clean_model
        from crawler.discovery import classify_snapshot
        for text, value in (("1,095.00", 1095.0), ("1'095.00", 1095.0), ("1.095,00", 1095.0), ("1 095,00", 1095.0),
                            ("895.00", 895.0), ("49.–", 49.0), ("1,345.00", 1345.0)):
            self.assertEqual(value, _price_number(text), text)
        self.assertEqual("1,095.00", _find_price("Preis CHF 1,095.00 inkl. MwSt").amount)
        self.assertIsNone(clean_model("Moderne Enthärtungsanlage für Ein- und Mehrfamilienhäuser", "AQUASAFE"))
        for title in ("Alb Clean Tankreiniger", "AQUASTOP Wasserstopp"):
            self.assertTrue(_looks_like_accessory(PageSnapshot(url="https://x.example/p", title=title, visible_text="")), title)
        ar12 = PageSnapshot(url="https://sws.example.ch/sws-ar12", title="SWS-AR12", visible_text="",
                            json_ld=['{"@type":"Product","name":"SWS-AR12","description":"Wasserveredelung mit Molekularmembrane 600GPD"}'])
        self.assertEqual("SYSTEM", classify_snapshot(ar12).value)

    def test_model_digits_are_not_prices_and_membrane_technology(self):
        import json
        from crawler.html_product import synthesize_product_jsonld
        from crawler.candidate_worker import _looks_like_accessory
        from extractor.category_rules import classify_technology
        from extractor.commerce_parser import _find_quote, _lookup
        html = ('<head><meta property="og:title" content="Campingfilter 12 Volt SWS-CA-12 - Swiss Water Systems"></head><body>'
                '<div>SWS-CA-12\n\t\t\t\n</div><div class="product-detail-price">CHF 1,095.00</div>'
                '<button>In den Warenkorb</button></body>')
        node = json.loads(synthesize_product_jsonld(html, "https://sws.example.ch/campingfilter"))
        self.assertEqual(1095.0, node["offers"]["price"])
        plain = '<title>Filter SWS-CA-12</title><p>SWS-CA-12\n\n CHF 1\'095.00</p><button>In den Warenkorb</button>'
        self.assertEqual(1095.0, json.loads(synthesize_product_jsonld(plain))["offers"]["price"])
        found = classify_technology("https://sws.example.ch/c", "Campingfilter 12 Volt", "", "", {}, find_quote=_find_quote,
                                    lookup=_lookup, keyword_text="Molekularmembran 600 GPD für Camping")
        self.assertEqual("Membrane Filtration", found[0])
        self.assertTrue(_looks_like_accessory(PageSnapshot(url="https://riva.example/wasserwirbler", title="riva Wasserwirbler", visible_text="")))

    def test_missing_fields_are_not_conflicts(self):
        from crawler.worker import real_conflicts
        missing = ["physical.dimensions_raw", "system.installation_type"]
        details = ["physical.dimensions_raw", "system.installation_type", "performance.rated_capacity",
                   "installation type not found on page", "performance.rated_capacity: 200 GPD vs 500 GPD"]
        self.assertEqual(["performance.rated_capacity: 200 GPD vs 500 GPD"], real_conflicts(details, missing))

    def test_discovery_paths(self):
        from crawler.discovery import _looks_like_product_path, url_priority, _catalog_score
        self.assertTrue(_looks_like_product_path("https://trinkklar.example/osmoseanlagen-1/infinity-basic"))
        self.assertFalse(_looks_like_product_path("https://trinkklar.example/osmoseanlagen-1"))
        self.assertIsNone(url_priority("https://burkhalter.example/datenblaetter_umkehrosmose_ro200"))
        self.assertGreaterEqual(_catalog_score("", "https://asana.example/umkehrosmoseanlagen"), 2)

    def test_accessory_paths_regional_shops_and_brand_as_model(self):
        from crawler.candidate_worker import _looks_like_accessory
        from crawler.official_sites import official_site_for_url
        for url, title in (("https://aquasafe.example/zubehoer/teflonband", "Teflonband"),
                           ("https://aquasafe.example/enthaertung/steuerplatine_enthaertungsanlage", "Steuerplatine Enthärtungsanlage"),
                           ("https://alb.example/p/erweiterungs-set-active", "Erweiterungs-Set Active"),
                           ("https://alb.example/p/travel", "Travel Anschluss-Set für Trinkwasserfilter")):
            self.assertTrue(_looks_like_accessory(PageSnapshot(url=url, title=title, visible_text="")), title)
        self.assertFalse(_looks_like_accessory(PageSnapshot(
            url="https://riva.example/kalkfilter-riva-mit-schlauchanschluss-set", title="Kalkfilter riva mit Schlauchanschluss-Set", visible_text="")))
        registry = {"alb-filter.com": {"brand": "Alb Filter"}}
        self.assertIsNone(official_site_for_url("https://alb-filter.ae/p/1", registry))
        self.assertIsNotNone(official_site_for_url("https://albfilter.de/p/1", registry))

    def test_worker_timeouts_and_sqlite_wal(self):
        import agent_worker
        self.assertEqual(600, min(agent_worker.COMMAND_TIMEOUTS["contacts"], agent_worker.JOB_TIMEOUT))
        with tempfile.TemporaryDirectory() as tmp:
            repository = ProductRepository(Path(tmp) / "agent.db")
            with repository._connect() as connection:
                self.assertEqual("wal", connection.execute("PRAGMA journal_mode").fetchone()[0])

    def test_shop_slogan_removed_from_product_name(self):
        import re as _re
        title = "riva Multi SLIM – Der Duschfilter für reines Wasser | riva"
        head = _re.split(r"\s+[|–—]\s+|\s+-\s+", title, maxsplit=1)[0].strip()
        self.assertEqual("riva Multi SLIM", head)

    def test_product_names_without_category_tails(self):
        from extractor.commerce_parser import extract_commerce_product
        def html(title, name):
            return (f'<html><head><title>{title}</title><script type="application/ld+json">'
                    f'{{"@type":"Product","name":"{name}","image":"https://r.example/a.jpg",'
                    f'"offers":{{"price":"99.00","priceCurrency":"EUR"}}}}</script></head><body><h1>{name}</h1>'
                    f'<p>{title}</p></body></html>')
        cases = [
            ("riva Multi SLIM Duschfilter | Bakterien- und Legionellenfilter", "riva Multi SLIM Duschfilter | Bakterien- und Legionellenfilter", "Multi SLIM", "riva", "riva Multi SLIM Duschfilter"),
            ("rivaALVA Life EM mit EM-Keramik &amp;amp; Edelstahlgehäuse – Schlauchanschlussset: Ja", "rivaALVA Life EM mit EM-Keramik &amp;amp; Edelstahlgehäuse – Schlauchanschlussset: Ja", "ALVA Life EM", "riva", "rivaALVA Life EM mit EM-Keramik & Edelstahlgehäuse"),
            ("TRINK K LAR - OSMOSE Wasserfilter", "TRINK K LAR - OSMOSE Wasserfilter", "Infinity Basic", "Aqua Felix", "Aqua Felix Infinity Basic"),
        ]
        for title, name, model, brand, expected in cases:
            snap = PageSnapshot(url="https://r.example/p", title=title, visible_text=f"{title} {model}",
                                raw_content=html(title, name), json_ld=[])
            product = extract_commerce_product("https://r.example/p", brand, model, snapshot=snap)
            product = product[0] if isinstance(product, tuple) else product
            self.assertEqual(expected, product.identity.product_name.value)

    def test_batch1_review_round(self):
        from crawler.candidate_worker import _language_alternates, _looks_like_accessory, clean_model
        from extractor.category_rules import classify_technology
        from extractor.commerce_parser import _find_quote, _lookup
        snap = PageSnapshot(url="https://frei.example/umkehrosmose/fatro-a200", title="Fatro A200", visible_text="",
                            raw_content='<link rel="alternate" hreflang="en" href="https://frei.example/en/reverse-osmosis/fatro-a200">'
                                        '<link rel="alternate" hreflang="x-default" href="https://frei.example/">')
        self.assertEqual(["https://frei.example/en/reverse-osmosis/fatro-a200"], _language_alternates(snap))
        self.assertIsNone(clean_model(".eu", "Evodrop"))
        found = classify_technology("https://t.example/infinity-protect", "Infinity Protect Osmose Wasserfilter", "", "", {},
                                    find_quote=_find_quote, lookup=_lookup)
        self.assertEqual("Reverse Osmosis", found[0])
        found = classify_technology("https://t.example/infinity-vital", "Infinity Vital Wasserfilter", "", "", {},
                                    find_quote=_find_quote, lookup=_lookup, keyword_text="Die Umkehrosmose Filteranlage für die Küche")
        self.assertEqual("Reverse Osmosis", found[0])
        for title in ("Kombifilter-Element 10 Zoll", "Doppel-Wasserfilter-Gehäuse - 1/2\" IG / Ja / Ja"):
            self.assertTrue(_looks_like_accessory(PageSnapshot(url="https://wm.example/p", title=title, visible_text="")), title)
        self.assertFalse(_looks_like_accessory(PageSnapshot(url="https://riva.example/p", title="rivaALVA Life EM mit EM-Keramik & Edelstahlgehäuse", visible_text="")))

    def test_review_round_two(self):
        from crawler.candidate_worker import _looks_like_accessory, clean_model, _page_language
        self.assertFalse(_looks_like_accessory(PageSnapshot(url="https://alb.example/products/trinkwasserfilter-element-nano",
                                                            title="Untertisch Nano", visible_text="")))
        self.assertTrue(_looks_like_accessory(PageSnapshot(url="https://wm.example/p", title="Doppel-Wasserfilter-Gehäuse (Größe M)", visible_text="")))
        self.assertTrue(_looks_like_accessory(PageSnapshot(url="https://frei.example/testomat-evo-th", title="Testomat EVO TH", visible_text="")))
        self.assertTrue(_looks_like_accessory(PageSnapshot(url="https://aquaphor.example/city-cool", title="Aquaphor City Cool 0.6L Flasche", visible_text="")))
        self.assertEqual("Osmo Pro 100", clean_model("Osmo Pro 100 EU", "Aquaphor"))
        from crawler.candidate_worker import _is_navigation_word
        self.assertTrue(_is_navigation_word("Wasseraufbereitung Schweiz"))
        self.assertTrue(_is_navigation_word("Patronenentsalzung"))
        self.assertEqual("en", _page_language(PageSnapshot(url="https://frei.example/en/x", title="", visible_text="")))

    def test_sent_cards_are_remembered(self):
        with tempfile.TemporaryDirectory() as tmp:
            repository = ProductRepository(Path(tmp) / "agent.db")
            self.assertEqual({}, repository.sent_card_hashes())
            repository.mark_card_sent("a:1", "h1")
            repository.mark_card_sent("a:1", "h2")
            self.assertEqual({"a:1": "h2"}, repository.sent_card_hashes())

    def test_inserts_listing_compatible_systems_and_housing_variants(self):
        from crawler.candidate_worker import _looks_like_accessory
        self.assertTrue(_looks_like_accessory(PageSnapshot(url="https://aquasafe.example/wasserbelebung/aktiv-filter", title="Aktiv-Filter",
                                                           visible_text="Aktiv-Filter Für AS5000 & AS5000FF mit oder ohne Anschluss-Set")))
        self.assertTrue(_looks_like_accessory(PageSnapshot(url="https://wm.example/p", title="Doppel-Wasserfilter-Gehäuse (Größe M) online kaufen", visible_text="")))
        self.assertFalse(_looks_like_accessory(PageSnapshot(url="https://aquasafe.example/as5000ff", title="AS5000FF Direktflussanlage",
                                                            visible_text="Umkehrosmose ohne Tank. Ersatzfilter für AS5000FF erhältlich.")))

    def test_page_headings_are_not_models(self):
        from crawler.candidate_worker import _is_navigation_word
        for heading in ("Get in Touch", "Know Your", "Compare Ionizers"):
            self.assertTrue(_is_navigation_word(heading), heading)
        self.assertFalse(_is_navigation_word("Signature Series 9"))

    def test_taps_alone_are_accessories(self):
        from crawler.candidate_worker import _looks_like_accessory
        self.assertTrue(_looks_like_accessory(PageSnapshot(url="https://bw.example/p", title="BLACKWATER 3-Wege Küchenarmatur Chrom", visible_text="")))
        self.assertFalse(_looks_like_accessory(PageSnapshot(url="https://x.example/p", title="RO 500 Umkehrosmose mit 3-Wege-Armatur", visible_text="")))
        self.assertTrue(_looks_like_accessory(PageSnapshot(url="https://x.example/p", title="Wassertest Set 10 Parameter", visible_text="")))

    def test_old_brand_junk(self):
        from crawler.candidate_worker import _looks_like_accessory
        junk = ["Einbau des Wasserfiltersystems inkl. Anfahrt", "Kombifilter FX 17 Carbon/Keimsperre (Vorfilter)",
                'Anschlussset 1" für Wasserfilteranlagen und Enthärtungsanlagen', "Filteranlagen Zubehör Anschluss 1-Zoll",
                "Hydrex™ Water Treatment Chemicals", "Webinare"]
        for title in junk:
            self.assertTrue(_looks_like_accessory(PageSnapshot(url="https://x.example/p", title=title, visible_text="")), title)
        keep = ["Umkehrosmoseanlage RO 400 mit Zubehör", "Osmoseanlage für Aquarium 300 GPD", "New Arctica Untertisch Trinkwasserfilter"]
        for title in keep:
            self.assertFalse(_looks_like_accessory(PageSnapshot(url="https://x.example/p", title=title, visible_text="")), title)

    def test_batch2_fixes(self):
        import os as _os
        from crawler.candidate_worker import _jsonld_product_name, _looks_like_accessory, _looks_like_category
        from crawler.discovery import classify_snapshot, url_priority
        from crawler.official_sites import add_official_alias, load_official_registry, official_site_for_url
        from extractor.category_rules import classify_technology
        from extractor.commerce_parser import _find_quote, _lookup
        # review names never become product names
        snap = PageSnapshot(url="https://wh.example/p", title="", visible_text="",
                            json_ld=['{"@type":"Product","review":[{"@type":"Review","name":"Alles Bestens"}],"name":"Wasserhaus Osmose 5"}'])
        self.assertEqual("Wasserhaus Osmose 5", _jsonld_product_name(snap))
        # French systems
        fr = PageSnapshot(url="https://merkur.example/osmoseur-domestique", title="Osmoseur domestique OD-5", visible_text="",
                          json_ld=['{"@type":"Product","name":"Osmoseur domestique OD-5"}'])
        self.assertEqual("SYSTEM", classify_snapshot(fr).value)
        self.assertEqual("Reverse Osmosis", classify_technology(fr.url, fr.title, "", "", {}, find_quote=_find_quote, lookup=_lookup)[0])
        # UV unit for RO systems is UV; RO with UV lamp stays RO
        self.assertEqual("UV Disinfection", classify_technology("u", "UV-Anlage für Osmoseanlagen", "", "", {}, find_quote=_find_quote, lookup=_lookup)[0])
        self.assertEqual("Reverse Osmosis", classify_technology("u", "Umkehrosmose RO 600 mit UV-C", "", "", {}, find_quote=_find_quote, lookup=_lookup)[0])
        # pages, sections and junk
        self.assertIsNone(url_priority("https://topaqua.example/infopaket/"))
        self.assertIsNone(url_priority("https://frei.example/entkalkungsanlage-kosten-schweiz"))
        self.assertTrue(_looks_like_category(PageSnapshot(url="https://aqmos.example/c/osmoseanlagen", title="Osmoseanlagen", visible_text="")))
        for title in ("Garantieverlängerung 5 Jahre", "Karton für Versand", "Gobelets 200 ml"):
            self.assertTrue(_looks_like_accessory(PageSnapshot(url="https://x.example/p", title=title, visible_text="")), title)
        # redirect aliases are official
        with tempfile.TemporaryDirectory() as tmp:
            _os.environ["WASSER_OFFICIAL_ALIASES"] = str(Path(tmp) / "aliases.json")
            try:
                add_official_alias("www.tappwater.co", "TAPP Water", "https://tappwater.at/")
                registry = load_official_registry("config/official_brand_domains.json")
                self.assertEqual("TAPP Water", official_site_for_url("https://tappwater.co/products/x", registry)["brand"])
                repository = ProductRepository(Path(tmp) / "agent.db")
                repository.enqueue_urls(["https://tappwater.co/p/1", "https://other.example/p/2"], "seed")
                self.assertEqual(["https://tappwater.co/p/1"], repository.queued_urls(domain="https://tappwater.at"))
            finally:
                _os.environ.pop("WASSER_OFFICIAL_ALIASES", None)

    def test_batch2_round2(self):
        import json
        from crawler.html_product import synthesize_product_jsonld
        from crawler.candidate_worker import _looks_like_category, _looks_like_accessory, clean_model
        from crawler.official_sites import alias_allowed
        from extractor.category_rules import classify_technology
        from extractor.commerce_parser import _find_quote, _lookup
        html = ('<div itemscope itemtype="https://schema.org/Product"><h1 itemprop="name">ENKI Direct Flow Umkehrosmoseanlage</h1>'
                '<div itemprop="review" itemscope itemtype="https://schema.org/Review"><span itemprop="name">guter Preis, tolle Anlage</span></div>'
                '<div itemprop="offers" itemscope itemtype="https://schema.org/Offer"><meta itemprop="price" content="899.00"><meta itemprop="priceCurrency" content="EUR"></div></div>')
        node = json.loads(synthesize_product_jsonld(html))
        self.assertEqual("ENKI Direct Flow Umkehrosmoseanlage", node["name"])
        self.assertEqual(899.0, node["offers"]["price"])
        for url in ("https://aqmos.example/c/filteranlagen/nitratfilteranlagen", "https://merkur.example/famille/adoucisseurs",
                    "https://frei.example/entkalkungsanlage-kosten-schweiz/"):
            self.assertTrue(_looks_like_category(PageSnapshot(url=url, title="X", visible_text="")), url)
        self.assertTrue(_looks_like_accessory(PageSnapshot(url="https://ak.example/p", title="+1 Jahr Herstellergarantie", visible_text="")))
        self.assertEqual("UV Disinfection", classify_technology("u", "GW300 Kompakt UV-Wasserfilter", "", "", {}, find_quote=_find_quote, lookup=_lookup)[0])
        self.assertEqual("BWT NEXT", clean_model("BWT NEXT, Adoucisseur d'eau calcaire", "CPED"))
        self.assertTrue(alias_allowed("tappwater.co", "TAPP Water", "https://tappwater.at/"))
        self.assertFalse(alias_allowed("facebook.com", "TAPP Water", "https://tappwater.at/"))
        self.assertFalse(alias_allowed("sedoparking.com", "Apic", "https://apic.example/"))
        self.assertFalse(alias_allowed("othershop.fr", "Apic", "https://apic.example/"))

    def test_same_page_keeps_identity(self):
        with tempfile.TemporaryDirectory() as tmp:
            repository = ProductRepository(Path(tmp) / "agent.db")
            self.assertEqual(repository.url_key("https://www.riva.example/duschfilter-riva-multi-slim/?utm_source=x&variant=2"),
                             repository.url_key("https://riva.example/duschfilter-riva-multi-slim"))
            self.assertNotEqual(repository.url_key("https://aqua-global.example/?mode=artikel&detailid=1189"),
                                repository.url_key("https://aqua-global.example/?mode=artikel&detailid=1457"))
            self.assertEqual("", repository.url_key("https://www.aqua-global.example/"))
            from extractor.category_rules import classify_technology
            from extractor.commerce_parser import _find_quote, _lookup
            self.assertEqual("UV Disinfection", classify_technology(
                "https://gewapur.example/gw300-kompakt-uv-wasserfilter-hr60", "GW300 Kompakt Osmose-Vorstufe", "", "", {},
                find_quote=_find_quote, lookup=_lookup)[0])

    def test_batch2_round3(self):
        from companies import company_name
        from crawler.candidate_worker import _looks_like_category
        self.assertEqual("Addolcitori Northstar", company_name("addolcitori-northstar.it", "Home", ""))
        self.assertEqual("Depursistemitalia", company_name("depursistemitalia.it", "Depuratore acqua casa", ""))
        self.assertEqual("North Star", company_name("north-star.fr", "", '<meta property="og:site_name" content="North Star">'))
        for url, title in (("https://north-star.fr/adoucisseurs-residentiels_1012173.html", "Adoucisseurs résidentiels"),
                           ("https://eau-naturelle.example/osmoseur/", "Osmoseur"),
                           ("https://boegli.example/entsalzungsanlagen/", "Entsalzungsanlage kaufen")):
            self.assertTrue(_looks_like_category(PageSnapshot(url=url, title=title, visible_text="")), url)
        self.assertFalse(_looks_like_category(PageSnapshot(url="https://north-star.fr/adoucisseur-d-eau-nsc-14l_1012891.html",
                                                           title="Adoucisseur d'eau NSC 14L", visible_text="")))

    def test_model_image_choice(self):
        from bs4 import BeautifulSoup
        from extractor.commerce_parser import _model_image
        ns = BeautifulSoup('<img src="/img/vide.gif"><img src="/img/lave-linge-web.jpg" width="1244">'
                           '<a href="ressources/10146/85/north-star-adoucisseur-nsc14l.png" class="wuFancyZoom">'
                           '<img alt="Adoucisseur, réf. NSC 14L" src="/ressources/10146/85/300_250_-north-star-adoucisseur-nsc14l.png"></a>', "html.parser")
        self.assertEqual("https://www.north-star.fr/ressources/10146/85/north-star-adoucisseur-nsc14l.png",
                         _model_image(ns, "https://www.north-star.fr/adoucisseur-d-eau-nsc-14l_1012891.html", "NSC 14L"))
        cped = BeautifulSoup('<img src="https://cped.example/next-mini.png" alt="BWT Next Mini 2-en-1">'
                             '<img src="https://cped.example/bwt-next_face.png?itok=x" alt="BWT Next">', "html.parser")
        self.assertEqual("https://cped.example/bwt-next_face.png?itok=x", _model_image(cped, "https://cped.example/p", "BWT NEXT"))


class Batch2ItalianAndRefillFixesTest(unittest.TestCase):
    def test_italian_service_pages_are_not_products(self):
        from crawler.discovery import url_priority
        for url in ("https://www.depursistemitalia.it/assistenza-tecnica", "https://www.depursistemitalia.it/azienda.php",
                    "https://www.depursistemitalia.it/contatti.php", "https://x.it/chi-siamo"):
            self.assertIsNone(url_priority(url), url)
        self.assertIsNotNone(url_priority("https://www.depursistemitalia.it/shop/addolcitore-acqua-ecologico"))

    def test_site_address_and_french_fragments_are_not_models(self):
        from crawler.candidate_worker import _is_navigation_word
        for bad in ("www.depursistemitalia.it", "depursistemitalia.it", "Adoucisseur d", "Membrane de rechange"):
            self.assertTrue(_is_navigation_word(bad), bad)
        self.assertFalse(_is_navigation_word("Luxis RO-UX-600G"))
        self.assertFalse(_is_navigation_word("MICRO ACQUA UF"))

    def test_refills_are_accessories(self):
        from crawler.candidate_worker import _looks_like_accessory
        for title in ("TAPP Water Nachfüllungen", "Filter refills 3-pack", "Membrane de rechange"):
            self.assertTrue(_looks_like_accessory(PageSnapshot(url="https://x/p", title=title, visible_text="")), title)
        self.assertFalse(_looks_like_accessory(PageSnapshot(url="https://x/p/countertop-ro-smr",
                                                            title="Countertop RO SMR", visible_text="")))

    def test_softener_and_uf_urls_beat_osmosis_menu_text(self):
        from extractor.category_rules import classify_technology
        from extractor.commerce_parser import _find_quote, _lookup
        menu = "Osmosi inversa | Addolcitore acqua ecologico | Ultrafiltrazione"
        tech = classify_technology("https://www.depursistemitalia.it/shop/addolcitore-acqua-ecologico", menu, menu, "", {},
                                   find_quote=_find_quote, lookup=_lookup)
        self.assertEqual("Ion Exchange Water Softening", tech[0])
        text = "MICRO ACQUA UF depuratore sottolavello. Osmosi inversa nel menu."
        tech = classify_technology("https://www.depursistemitalia.it/shop/micro-acqua-uf", text, text, "", {},
                                   find_quote=_find_quote, lookup=_lookup)
        self.assertEqual("Ultrafiltration", tech[0])
        ro = "Osmosi inversa RO 5 stadi"
        tech = classify_technology("https://x.it/shop/osmosi-inversa-5", ro, ro, "", {}, find_quote=_find_quote, lookup=_lookup)
        self.assertEqual("Reverse Osmosis", tech[0])


class Batch2Round3Test(unittest.TestCase):
    def _snap(self, url, title, text=""):
        return PageSnapshot(url=url, title=title, visible_text=text)

    def test_service_pages_and_index_are_not_products(self):
        from crawler.candidate_worker import _looks_like_category
        for url, title in (("https://www.depursistemitalia.it/azienda.php", "Chi Siamo"),
                           ("https://www.depursistemitalia.it/contatti.php", "Contatti"),
                           ("https://www.depursistemitalia.it/assistenza-tecnica", "Assistenza"),
                           ("https://www.depursistemitalia.it/carrello", "Carrello"),
                           ("https://apic.fr/index.php", "APIC - Adoucisseurs")):
            self.assertTrue(_looks_like_category(self._snap(url, title)), url)
        self.assertFalse(_looks_like_category(self._snap("https://x.it/shop/dolce-acqua-20", "DOLCE ACQUA 20")))

    def test_models_from_the_address(self):
        from crawler.candidate_worker import _model_from_slug, _extend_model_from_slug, _add_variant_parts
        self.assertEqual("Zetes 22L", _model_from_slug("https://apic.fr/adoucisseur-apic-zetes-22l", "APIC"))
        self.assertEqual("DOLCE ACQUA 20", _extend_model_from_slug("DOLCE", "https://x.it/shop/dolce-acqua-20"))
        self.assertEqual("DOLCE ACQUA ECO 12", _extend_model_from_slug("DOLCE", "https://x.it/shop/dolce-acqua-eco-12"))
        self.assertEqual("FRESH ACQUA OSMO WG", _extend_model_from_slug("FRESH ACQUA OSMO", "https://x.it/fresh-acqua-osmo-wg"))
        self.assertEqual("Quella Life", _extend_model_from_slug("Quella Life", "https://x.de/quella-life-untertisch-wasserfilter"))
        self.assertEqual("25L Fleck 5600 SXT", _add_variant_parts("25L", self._snap(
            "https://apic.fr/adoucisseur-25l-fleck-5600-sxt", "APIC 25L")))
        self.assertEqual("25L Canature Kit", _add_variant_parts("25L", self._snap(
            "https://apic.fr/adoucisseur-25l-canature-avec-kit", "APIC 25L")))
        self.assertEqual("NSC 14L", _add_variant_parts("NSC 14L", self._snap("https://x/nsc-14l", "North Star NSC 14L")))

    def test_old_accessory_record_does_not_block_a_system(self):
        from crawler.candidate_worker import _superseded_accessory
        self.assertTrue(_superseded_accessory("https://apic.fr/membrane-de-rechange-ro-ux-600g", "Membrane de rechange",
                                              "https://apic.fr/osmoseur-luxis-ro-ux-600g"))
        self.assertFalse(_superseded_accessory("https://apic.fr/osmoseur-luxis-ro-ux-600g", "Luxis RO-UX-600G",
                                               "https://apic.fr/osmoseur-luxis-ro-ux-600g-v2"))

    def test_brand_written_without_space_is_verbatim(self):
        import re as _re
        words = _re.findall(r"[^\W_]+", "TAPP Water")
        pattern = r"(?<![^\W_])" + r"[\W_]*".join(map(_re.escape, words)) + r"(?![^\W_])"
        self.assertEqual("Tappwater", _re.search(pattern, "Shop at Tappwater today", _re.I).group(0))

    def test_dns_failure_is_not_retried(self):
        import requests
        from crawler.politeness import _dns_failure
        self.assertTrue(_dns_failure(requests.ConnectionError("Failed to resolve 'tappwater.at' ([Errno -2] Name or service not known)")))
        self.assertFalse(_dns_failure(requests.Timeout("Read timed out")))

    def test_countertop_urls_are_water_products(self):
        from crawler.discovery import url_priority
        self.assertEqual(1, url_priority("https://tappwater.co/products/countertop-eu"))


class Batch2Round4Test(unittest.TestCase):
    def test_prestashop_ids_and_stop_words(self):
        from crawler.candidate_worker import _model_from_slug, _extend_model_from_slug
        cases = {"https://apic.fr/604-adoucisseur-apic-poseidon-26l": "Poseidon 26L",
                 "https://apic.fr/553-adoucisseur-apic-zetes-12-litres": "Zetes 12L",
                 "https://apic.fr/148-adoucisseur-apic-22l-thetis": "22L Thetis",
                 "https://apic.fr/552-adoucisseur-apic-zetes-22l-mise-en-service-gratuite": "Zetes 22L",
                 "https://apic.fr/817-adoucisseur-apic-doris-12l-avec-accessoires-mise-en-service-gratuite": "Doris 12L",
                 "https://apic.fr/256-iris-14-litres-mural": "Iris 14L"}
        for url, model in cases.items():
            self.assertEqual(model, _model_from_slug(url, "APIC"), url)
        self.assertEqual("Frigogasatore FRESH ACQUA OSMO WG",
                         _extend_model_from_slug("Frigogasatore FRESH", "https://x.it/fresh-acqua-osmo-wg"))
        self.assertEqual("Frigogasatore FRESH ACQUA OSMO IN",
                         _extend_model_from_slug("Frigogasatore FRESH", "https://x.it/fresh-acqua-osmo-in"))


class Batch2Round5Test(unittest.TestCase):
    def test_flexible_quotes(self):
        from extractor.commerce_parser import _flex_quote
        self.assertEqual("Dolce Acqua 20", _flex_quote("DOLCE ACQUA 20", "Addolcitore Dolce Acqua 20 per casa"))
        self.assertEqual("Zetes 12 litres", _flex_quote("Zetes 12L", "Adoucisseur Zetes 12 litres"))
        self.assertEqual("Dolce", _flex_quote("DOLCE 28", "Addolcitore Dolce compatto"))
        self.assertEqual("", _flex_quote("Luxis", "nothing here"))

    def test_plural_section_titles_are_categories(self):
        from crawler.candidate_worker import _looks_like_category
        for title in ("Oxidationsfilteranlagen", "Addolcitori professionali serie SVFD duplex"):
            self.assertTrue(_looks_like_category(PageSnapshot(url="https://x/p/a", title=title, visible_text="")), title)
        self.assertFalse(_looks_like_category(PageSnapshot(url="https://x/p/a", title="Enthärtungsanlage softliQ SD21", visible_text="")))

    def test_rename_product_keeps_the_row(self):
        import tempfile, os
        from database.repository import ProductRepository
        with tempfile.TemporaryDirectory() as tmp:
            repo = ProductRepository(os.path.join(tmp, "a.sqlite"))
            with repo._connect() as c:
                c.execute("INSERT INTO products (brand, model, status, source_url, product_json) VALUES (?,?,?,?,?)",
                          ("APIC", "25L", "VERIFIED", "https://apic.fr/606-x", '{"identity": {"model": {"value": "25L"}}}'))
            row = repo.product_by_source_url("https://apic.fr/606-x", "APIC")
            repo.rename_product(row["id"], "25L Fleck 5600 SXT")
            self.assertEqual("25L Fleck 5600 SXT", repo.product_by_source_url("https://apic.fr/606-x", "APIC")["model"])


class Batch2Round6Test(unittest.TestCase):
    def test_one_word_section_pages(self):
        from crawler.candidate_worker import _looks_like_category
        for url, title in (("https://www.gruenbeck.de/kalkschutz", "Kalkschutz"),
                           ("https://www.gruenbeck.de/produkte/automatikfilter", "Automatikfilter | Grünbeck"),
                           ("https://www.gruenbeck.de/feinfilter", "Feinfilter")):
            self.assertTrue(_looks_like_category(PageSnapshot(url=url, title=title, visible_text="")), url)
        self.assertFalse(_looks_like_category(PageSnapshot(url="https://x.de/p/evodescale", title="Evodescale", visible_text="")))

    def test_phrase_is_not_a_company_name(self):
        from companies import company_name
        self.assertEqual("Agua10", company_name("agua10.com", "Tratamiento de Agua", ""))


class CompanyNamePhraseTest(unittest.TestCase):
    def test_real_names_with_water_words_stay(self):
        from companies import company_name
        self.assertEqual("Eau Naturelle", company_name("eau-naturelle.fr", "Eau Naturelle", ""))
        self.assertEqual("Agua10", company_name("agua10.com", "Tratamiento de Agua", ""))


class Batch3SelectionTest(unittest.TestCase):
    def _snap(self, url, title, jsonld=None):
        import json as _json
        return PageSnapshot(url=url, title=title, visible_text="", json_ld=[_json.dumps(jsonld)] if jsonld else [])

    def test_dealer_products_are_foreign(self):
        from crawler.candidate_worker import foreign_brand
        self.assertEqual("BWT", foreign_brand(self._snap("https://aquadux.es/p/perla", "Descalcificador BWT Perla Silk"), "Aquadux"))
        self.assertEqual("Kinetico", foreign_brand(self._snap("https://aquadux.es/p/k5", "Kinetico K5"), "Aquadux"))
        self.assertEqual("Autotrol", foreign_brand(self._snap("https://aquadux.es/p/a", "Autotrol 255 Logix"), "Aquadux"))
        self.assertEqual("ELGA", foreign_brand(self._snap("https://rheno-purewater.ch/p/q", "PURELAB Quest",
                                                          {"@type": "Product", "name": "PURELAB Quest", "brand": "ELGA"}), "Rheno Purewater"))
        self.assertIsNone(foreign_brand(self._snap("https://apic.fr/606-adoucisseur-25l-fleck-5600-sxt", "APIC 25L Fleck 5600 SXT"), "APIC"))
        self.assertIsNone(foreign_brand(self._snap("https://www.bwt.com/de/p/perla", "BWT Perla Silk"), "BWT"))
        self.assertIsNone(foreign_brand(self._snap("https://apic.fr/p", "APIC Zetes",
                                                   {"@type": "Product", "name": "Zetes", "brand": "APIC France"}), "APIC"))

    def test_city_pages_news_and_spare_parts(self):
        from crawler.candidate_worker import _looks_like_category, _looks_like_article, _looks_like_accessory
        self.assertTrue(_looks_like_category(self._snap("https://scalebuster.es/andalucia/descalcificador-marbella/", "Descalcificador en Marbella | ScaleBuster")))
        self.assertTrue(_looks_like_article(self._snap("https://scalebuster.es/actualidad/cal-en-casa/", "La cal en casa")))
        for title in ("Bypass", "Cabinet", "Portafiltro 10\"", "Wash Ball"):
            self.assertTrue(_looks_like_accessory(self._snap("https://x.it/p/a", title)), title)
        self.assertFalse(_looks_like_accessory(self._snap("https://apic.fr/p/a", "Adoucisseur APIC 25L avec by-pass")))

    def test_d_eau_is_not_a_model_code(self):
        from crawler.candidate_worker import _model_code
        self.assertIsNone(_model_code(self._snap("https://apic.fr/148-adoucisseur-d-eau-22l-thetis.html", "Adoucisseur Thetis")))


class PublishedCardsRegressionTest(unittest.TestCase):
    def _snap(self, url, title, raw="", jsonld=None):
        import json as _json
        return PageSnapshot(url=url, title=title, visible_text="", raw_content=raw,
                            json_ld=[_json.dumps(jsonld)] if jsonld else [])

    def test_valve_softener_keeps_its_model(self):
        from crawler.candidate_worker import _model_from_slug
        self.assertEqual("25L", _model_from_slug("https://www.apic.fr/611-adoucisseur-d-eau-25l-vanne-fleck-5600-sxt.html", "APIC"))
        self.assertEqual("25L", _model_from_slug("https://www.apic.fr/612-adoucisseur-25l", "APIC"))

    def test_product_pages_with_plural_titles_or_class_addresses(self):
        from crawler.candidate_worker import _looks_like_category
        qube = self._snap("https://www.josmose.fr/qube-r", "Osmoseurs industriels personnalisables sur josmose.fr",
                          raw="<h1>QUBE-R - Osmoseur Industriel 200 à 400 l/h</h1>")
        self.assertFalse(_looks_like_category(qube))
        eau = self._snap("https://eau-naturelle.fr/osmoseur/", "Osmoseur 700 GPD à débit direct")
        self.assertFalse(_looks_like_category(eau))
        self.assertTrue(_looks_like_category(self._snap("https://eau-naturelle.fr/osmoseur/", "Osmoseur")))

    def test_libertos_is_not_extended(self):
        from crawler.candidate_worker import _extend_model_from_slug, clean_model
        self.assertEqual("Libertos", _extend_model_from_slug("Libertos", "https://www.josmose.fr/libertos-a-osmoseur-fontaine-75gpd-mobile"))
        self.assertEqual("Libertos", clean_model("Libertos à", "OJA"))

    def test_model_spelling_follows_the_stored_record(self):
        import tempfile, os
        from database.repository import ProductRepository
        with tempfile.TemporaryDirectory() as tmp:
            repo = ProductRepository(os.path.join(tmp, "a.sqlite"))
            with repo._connect() as c:
                c.execute("INSERT INTO products (brand, model, status, source_url, product_json) VALUES (?,?,?,?,?)",
                          ("North Star", "NSC 17L", "VERIFIED", "https://x/nsc-17l", "{}"))
            self.assertEqual("NSC 17L", repo.model_spelling("North Star", "NSC-17L"))
            self.assertIsNone(repo.model_spelling("North Star", "NSC 42L"))

    def test_owned_brands_are_not_foreign(self):
        from crawler.candidate_worker import foreign_brand
        self.assertIsNone(foreign_brand(self._snap("https://www.pentair.eu/p/everpure-h-104", "Everpure H-104"), "Pentair"))



class ApicKitRegressionTest(unittest.TestCase):
    def test_kit_variants_keep_their_published_models(self):
        from crawler.candidate_worker import _model_from_slug, _add_variant_parts, clean_model
        base = "https://www.apic.fr/adoucisseurs-d-eau/"
        cases = {
            "606-adoucisseur-d-eau-25l-vanne-fleck-5600-sxt-complet-avec-accessoires-3497389634464.html": "25L Fleck 5600 SXT Kit",
            "607-adoucisseur-d-eau-30l-fleck-5600sxt-complet-avec-accessoires-3497389634471.html": "30L Fleck 5600 SXT Kit",
            "608-adoucisseur-d-eau-18l-vanne-canature-complet-avec-accessoires-3497389634501.html": "18L Canature Kit",
        }
        for slug, expected in cases.items():
            snap = PageSnapshot(url=base + slug, title="APIC", visible_text="")
            self.assertEqual(expected, _add_variant_parts(_model_from_slug(snap.url, "APIC"), snap), slug)
        self.assertEqual("Libertos", clean_model("Libertos à eau osmosée", "OJA"))
        for whole in ("Filtre à eau sous évier", "Filtre à eau Pure 200", "Fontaine à eau Aqua 5", "Carafe à filtre Nova",
                      "Osmoseur 700 GPD à débit direct"):
            self.assertNotIn(clean_model(whole, "Fluide"), {"Filtre", "Fontaine", "Carafe", "Osmoseur"}, whole)
        self.assertEqual("Skin & Hair", clean_model("Skin &amp;amp;amp; Hair", "riva"))


class Batch3SmallFixesTest(unittest.TestCase):
    def test_plural_phrases_and_consumables(self):
        from companies import company_name
        from crawler.candidate_worker import _looks_like_accessory
        self.assertEqual("Depuralba", company_name("depuralba.com", "Tratamientos de agua", ""))
        for title in ("Calcite 22,4 kg", "Mischbettharz 25 l Sack", "BAXERO Desinfektionslösung"):
            self.assertTrue(_looks_like_accessory(PageSnapshot(url="https://alfiltra.de/p/x", title=title, visible_text="")), title)


class Batch3DealerRound2Test(unittest.TestCase):
    def test_accented_and_late_foreign_brands(self):
        from crawler.candidate_worker import foreign_brand, _looks_like_category
        snap = lambda url, title: PageSnapshot(url=url, title=title, visible_text="")
        self.assertEqual("Kinetico", foreign_brand(snap("https://depuralba.com/p/k", "Descalcificador Kinético Premier"), "Depuralba"))
        self.assertEqual("EcoWater", foreign_brand(snap("https://depuralba.com/p/e", "Descalcificador doméstico volumétrico Ecowater ESM 11"), "Depuralba"))
        self.assertIsNone(foreign_brand(snap("https://www.ecowater.it/p/evolution", "Ecowater eVOLUTION Boost 300"), "Ecowater Systems"))
        self.assertIsNone(foreign_brand(snap("https://depuralba.com/p/plus", "Ósmosis inversa Plus"), "Depuralba"))
        for path in ("cerca-un-concessionario", "diventa-un-concessionario", "ricerca-e-sviluppo"):
            self.assertTrue(_looks_like_category(snap(f"https://www.ecowater.it/{path}", "Ecowater")), path)


class Batch3Round3Test(unittest.TestCase):
    def test_one_language_per_shop(self):
        from crawler.discovery import one_language
        urls = ["https://bbagua.com/en/p/a", "https://bbagua.com/en/p/b", "https://bbagua.com/pt-pt/p/a2", "https://bbagua.com/pt-pt/p/b2"]
        self.assertEqual(urls[:2], one_language(urls))
        mixed = ["https://x.es/p/a", "https://x.es/p/b", "https://x.es/p/c", "https://x.es/en/p/a", "https://x.es/fr/p/a"]
        self.assertEqual(mixed[:3], one_language(mixed))
        self.assertEqual(["https://x.de/p/a"], one_language(["https://x.de/p/a"]))

    def test_names_with_apostrophes_kits_and_article_numbers(self):
        from crawler.candidate_worker import _model_from_official_title, resolve_identity
        snap = PageSnapshot(url="https://durlem.be/p/kit-opure", title="Kit O'Pure fontaine", visible_text="")
        self.assertEqual("O'Pure", _model_from_official_title(snap, "Durlem", None))

    def test_dutch_and_spanish_spare_parts(self):
        from crawler.candidate_worker import _looks_like_accessory, foreign_brand
        for title in ("Membraan 75 GPD", "Onthardingszout 25 kg", "Harscleaner 1 l", "Voorfilter sediment", "Kit acople manómetro",
                      "Entrada 3/8", "Siliphos-Kartusche", "Keukenkraan RVS"):
            self.assertTrue(_looks_like_accessory(PageSnapshot(url="https://x.nl/p/a", title=title, visible_text="")), title)
        self.assertEqual("Ecosoft", foreign_brand(PageSnapshot(url="https://aqua-at-home.nl/p/e", title="Ecosoft RObust 1000", visible_text=""), "Aqua at Home"))


class SitemapDiscoveryFixesTest(unittest.TestCase):
    def _run(self, files, home):
        from unittest import mock
        import crawler.sitemap as sm
        def fake(url):
            if url not in files:
                raise OSError("404")
            return files[url].encode(), "text/xml"
        with mock.patch.object(sm, "_download", side_effect=fake):
            return sm.discover_sitemap_product_urls_sync(home, pages_fallback=True)

    def _urlset(self, *urls):
        return "<urlset xmlns='http://www.sitemaps.org/schemas/sitemap/0.9'>" + "".join(f"<url><loc>{u}</loc></url>" for u in urls) + "</urlset>"

    def _index(self, *urls):
        return "<sitemapindex xmlns='http://www.sitemaps.org/schemas/sitemap/0.9'>" + "".join(f"<sitemap><loc>{u}</loc></sitemap>" for u in urls) + "</sitemapindex>"

    def test_wordpress_products_without_www_and_private_sitemaps_skipped(self):
        files = {
            "https://www.water-tech.be/wp-sitemap.xml": self._index("https://www.water-tech.be/wp-sitemap-posts-product-1.xml",
                                                                    "https://www.water-tech.be/wp-sitemap-posts-newsletter-1.xml"),
            "https://www.water-tech.be/wp-sitemap-posts-product-1.xml": self._urlset("https://www.water-tech.be/produit/adoucisseur-ergo/",
                                                                                   "https://www.water-tech.be/produit/flipper/"),
            "https://www.water-tech.be/wp-sitemap-posts-newsletter-1.xml": self._urlset("https://www.water-tech.be/newsletter/jean-dupont/"),
        }
        found = self._run(files, "https://www.water-tech.be/")
        self.assertEqual({"https://www.water-tech.be/produit/adoucisseur-ergo", "https://www.water-tech.be/produit/flipper"}, set(found))

    def test_broken_robots_line_and_page_fallback(self):
        files = {
            "https://eurofontanilla.es/robots.txt": "Sitemap: https://https://www.eurofontanilla.es/sitemap_index.xml",
            "https://www.eurofontanilla.es/sitemap_index.xml": self._index("https://www.eurofontanilla.es/page-sitemap.xml"),
            "https://www.eurofontanilla.es/page-sitemap.xml": self._urlset(
                "https://www.eurofontanilla.es/descalcificadores/descalcificador-compacto-lizer/",
                "https://www.eurofontanilla.es/osmosis-inversa-domestica/osmotic-smart-concept/",
                "https://www.eurofontanilla.es/contacto/"),
        }
        found = self._run(files, "https://eurofontanilla.es/")
        self.assertIn("https://www.eurofontanilla.es/descalcificadores/descalcificador-compacto-lizer", found)
        self.assertNotIn("https://www.eurofontanilla.es/contacto", found)


class BbaguaLanguageTest(unittest.TestCase):
    def test_published_language_wins_and_models_cleaned(self):
        from crawler.discovery import one_language
        from crawler.candidate_worker import clean_model
        urls = ["https://bbagua.com/tienda/a", "https://bbagua.com/tienda/b", "https://bbagua.com/tienda/c",
                "https://bbagua.com/en/shop/a", "https://bbagua.com/pt-pt/loja/b"]
        self.assertEqual(urls[3:4], one_language(urls, ["en", "en", "pt-pt"]))
        self.assertEqual(urls[:3], one_language(urls))
        self.assertEqual("Ceramic Pilot 2.5", clean_model("Ceramic Pilot 2.5. Descalcificador", "Bbagua"))

    def test_osiris_code_from_title_or_address(self):
        from crawler.candidate_worker import resolve_identity
        snap = PageSnapshot(url="https://bbagua.com/tienda/descalcificador-osiris-1-bbagua", title="Descalcificador Osiris-1 Bbagua", visible_text="")
        self.assertEqual("Osiris-1", resolve_identity(snap, {"bbagua.com": {"brand": "Bbagua", "domain": "bbagua.com", "evidence_url": "https://bbagua.com/"}})[1])

    def test_address_codes_do_not_cut_versions(self):
        from crawler.candidate_worker import resolve_identity, _extend_model_from_slug
        reg = {"bbagua.com": {"brand": "Bbagua", "domain": "bbagua.com", "evidence_url": "https://bbagua.com/"}}
        snap = PageSnapshot(url="https://bbagua.com/tienda/descalcificador-pilot-2-5-osmosis-inversa-efficient",
                            title="Pack de Tratamiento: Ceramic Pilot 2.5 + Efficient", visible_text="")
        self.assertNotEqual("Pilot-2", resolve_identity(snap, reg)[1])
        self.assertEqual("DOLCE ECO 12", _extend_model_from_slug("DOLCE", "https://x.it/shop/dolce-acqua-eco-12").replace("ACQUA ", ""))


class Batch3Round4Test(unittest.TestCase):
    def test_ergo_is_a_product_and_spanish_info_pages_skipped(self):
        from crawler.candidate_worker import _looks_like_category
        from crawler.discovery import url_priority
        self.assertFalse(_looks_like_category(PageSnapshot(url="https://www.water-tech.be/produit/adoucisseur-ergo", title="Adoucisseur ERGO", visible_text="")))
        self.assertTrue(_looks_like_category(PageSnapshot(url="https://x.fr/adoucisseurs-residentiels", title="Adoucisseurs résidentiels", visible_text="")))
        for path in ("garantia", "contacto", "mantenimiento", "empresa", "plan-renove"):
            self.assertIsNone(url_priority(f"https://www.eurofontanilla.es/{path}/"), path)

    def test_theme_share_image_is_not_the_product(self):
        from bs4 import BeautifulSoup
        from extractor.commerce_parser import _primary_image
        html = ('<meta property="og:image" content="https://www.water-tech.be/wp-content/themes/wt/img/share-header.jpg">'
                '<img src="https://www.water-tech.be/wp-content/uploads/2023/05/flipper.jpg">')
        self.assertEqual("https://www.water-tech.be/wp-content/uploads/2023/05/flipper.jpg",
                         _primary_image({}, BeautifulSoup(html, "html.parser"), "https://www.water-tech.be/produit/flipper/"))


class BbaguaEnglishPagesTest(unittest.TestCase):
    def test_service_pages_and_trailing_dot(self):
        from crawler.candidate_worker import _looks_like_category, clean_model
        for path in ("carrito", "frequently-asked-questions", "join-sat-bbagua", "technical-service", "work-with-us"):
            self.assertTrue(_looks_like_category(PageSnapshot(url=f"https://bbagua.com/en/{path}", title="Bbagua", visible_text="")), path)
        self.assertEqual("EUR 35", clean_model("EUR 35.", "Bbagua"))


class DiscoverProgressTest(unittest.TestCase):
    def test_each_run_moves_on_and_accessories_come_last(self):
        import asyncio, tempfile, os, types
        from unittest import mock
        import wasser_agent as wa
        from database.repository import ProductRepository
        urls = [f"https://shop.example/product/sys-{i}" for i in range(30)] + ["https://shop.example/accessories/hose"]
        urls = urls[-1:] + urls[:-1]
        class Meter:
            job_id = "j"
            def consume(self, *a, **k): pass
            def event(self, *a, **k): pass
        with tempfile.TemporaryDirectory() as tmp, \
                mock.patch.object(wa, "discover_sitemap_product_urls", new=mock.AsyncMock(return_value=urls)), \
                mock.patch.object(wa, "resolve_redirect_alias", side_effect=lambda root, brand: root), \
                mock.patch("crawler.official_sites._aliases_path", return_value=__import__("pathlib").Path(tmp) / "aliases.json"):
            repo = ProductRepository(os.path.join(tmp, "a.sqlite"))
            args = types.SimpleNamespace(domain="https://shop.example", brand="Shop", query=None, category="", search_limit=5,
                                         country="DE", language="de", domain_limit=3, max_depth=3, max_products=20)
            first = asyncio.run(wa.discover_products(repo, Meter(), args))
            second = asyncio.run(wa.discover_products(repo, Meter(), args))
        self.assertEqual(20, first["product_urls"])
        self.assertEqual(11, second["product_urls"])  # the other 10 systems and, last, the accessory
        self.assertEqual(20, second["already_known"])


class WaveFixesTest(unittest.TestCase):
    def test_parts_sections_wipes_and_thumbnails(self):
        from crawler.candidate_worker import _looks_like_accessory, _looks_like_category, _looks_like_article
        from extractor.commerce_parser import _absolute_image
        snap = lambda url, title: PageSnapshot(url=url, title=title, visible_text="")
        self.assertTrue(_looks_like_accessory(snap("https://bbagua.com/en/spare-parts-and-consumables/membrane-75", "RO membrane 75 GPD")))
        self.assertTrue(_looks_like_accessory(snap("https://riva.de/p/tuecher", "Reinigungstücher 10 Stück")))
        for path in ("nuestros-productos", "osmosis", "servicios"):
            self.assertTrue(_looks_like_category(snap(f"https://depuralba.com/{path}/", "Depuralba")), path)
        self.assertTrue(_looks_like_article(snap("https://riva.de/legionellen", "Legionellen im Trinkwasser")))
        self.assertEqual("https://bbagua.com/wp-content/uploads/2024/01/eur-35.jpg",
                         _absolute_image("https://bbagua.com/wp-content/uploads/2024/01/eur-35-150x150.jpg", "https://bbagua.com/en/p"))

    def test_site_name_with_brand_matches_agent_model(self):
        import json, tempfile, os
        from crawler.catalog_guard import find_existing_site_product
        with tempfile.TemporaryDirectory() as tmp:
            path = os.path.join(tmp, "p.json")
            open(path, "w").write(json.dumps([{"id": 1, "brand": "Bbagua", "name": "Bbagua EUR 35"}]))
            self.assertIsNotNone(find_existing_site_product("Bbagua", "EUR 35", path))
            self.assertIsNone(find_existing_site_product("Bbagua", "EUR 50", path))

    def test_products_inside_sections_stay_products(self):
        from crawler.candidate_worker import _looks_like_category
        snap = lambda url, title: PageSnapshot(url=url, title=title, visible_text="")
        for url, title in (("https://durlem.be/portfolio/home-water-connect/", "Home Water Connect"),
                           ("https://depuralba.com/nuestros-productos/descalcificadores/descalcificador-depura-250/", "Descalcificador Depura 250"),
                           ("https://depuralba.com/nuestros-productos/descalcificadores/descalcificador-mini-lcd/", "Descalcificador Mini LCD"),
                           ("https://depuralba.com/nuestros-productos/descalcificadores/descalcificador-nssr-160/", "Descalcificador NSSR 160")):
            self.assertFalse(_looks_like_category(snap(url, title)), url)

    def test_sector_pages_and_single_cloth(self):
        from crawler.candidate_worker import _looks_like_category, _looks_like_accessory
        snap = lambda url, title: PageSnapshot(url=url, title=title, visible_text="")
        self.assertTrue(_looks_like_category(snap("https://riva.de/legionellenfilter-einrichtungen/", "Legionellenfilter für Einrichtungen")))
        self.assertFalse(_looks_like_category(snap("https://riva.de/legionellenfilter-riva-l1/", "riva Legionellenfilter L1")))
        self.assertTrue(_looks_like_accessory(snap("https://riva.de/p/tuch", "Profi-Mikrofasertuch")))

    def test_logo_share_images_and_prestashop_thumbnails(self):
        from bs4 import BeautifulSoup
        from extractor.commerce_parser import _primary_image, _absolute_image
        for og in ("https://media.aqmos.com/AQMOS-MAIN-LOGO.png", "https://misterwater.eu/og/teilen-standard.jpg",
                   "https://example.com/1200x630.png", "https://x.co.uk/styles/menu_image/public/vwt-markets.jpg"):
            html = f'<meta property="og:image" content="{og}">'
            self.assertEqual("", _primary_image({}, BeautifulSoup(html, "html.parser"), "https://x.example/p/a"), og)
        self.assertEqual("https://apic.fr/1234-large_default/zetes.jpg", _absolute_image("https://apic.fr/1234-cart_default/zetes.jpg", "https://apic.fr/p"))

    def test_service_worlds_and_consumable_sections(self):
        from crawler.candidate_worker import _looks_like_category, _looks_like_accessory
        snap = lambda url, title: PageSnapshot(url=url, title=title, visible_text="")
        for url in ("https://aquasafe.de/servicewelt", "https://aquasafe.de/einbauservice", "https://sws.swiss/das-system/",
                    "https://aqua-service.ch/gewerbeimmobilien/"):
            self.assertTrue(_looks_like_category(snap(url, "Seite")), url)
        self.assertTrue(_looks_like_accessory(snap("https://traitementdeleau.fr/consommables-et-accessoires-adoucisseur/sel-25kg", "Sel 25 kg")))
