<?php

namespace Tests\Unit;

use App\Support\Taxonomy;
use PHPUnit\Framework\TestCase;

class TaxonomyTest extends TestCase
{
    public function test_agent_profile_labels_map_to_site_categories(): void
    {
        $this->assertSame('drinking-water-filters', Taxonomy::slugFor('Water Filtration'));
        $this->assertSame('drinking-water-filters', Taxonomy::slugFor('Ultrafiltration'));
        $this->assertSame('drinking-water-filters', Taxonomy::slugFor('Activated Carbon'));
        $this->assertSame('under-sink-ro', Taxonomy::slugFor('Under Sink', 'Osmoseanlage Untertisch'));
        $this->assertSame('drinking-water-filters', Taxonomy::slugFor('Under Sink', 'Alb Filter Active'));
        $this->assertSame('whole-house', Taxonomy::slugFor('Uv Disinfection'));
        $this->assertSame('water-softeners', Taxonomy::slugFor('Water Softener'));
    }
}
