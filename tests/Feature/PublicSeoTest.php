<?php

namespace Tests\Feature;

use App\Models\ContentNode;
use App\Models\ContentNodeTranslation;
use App\Models\Edition;
use App\Models\Law;
use App\Models\LawTranslation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicSeoTest extends TestCase
{
    use RefreshDatabase;

    public function test_root_renders_public_laws_index(): void
    {
        $this->get('/?lang=en')
            ->assertOk()
            ->assertViewIs('laws.list');
    }

    public function test_public_responses_include_basic_security_headers(): void
    {
        $this->get('/?lang=en')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()')
            ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');
    }

    public function test_laws_path_redirects_to_root_laws_index(): void
    {
        $this->get('/laws?edition=3&lang=en')
            ->assertRedirect(route('laws.index', ['edition' => 3, 'lang' => 'en']));
    }

    public function test_public_law_page_renders_core_seo_metadata(): void
    {
        $edition = Edition::create([
            'name' => '2026/27',
            'code' => '2026-27',
            'year_start' => 2026,
            'year_end' => 2027,
            'status' => 'published',
            'is_active' => true,
        ]);

        $law = Law::create([
            'edition_id' => $edition->id,
            'law_number' => '1',
            'slug' => 'law-1-the-field-of-play',
            'sort_order' => 1,
            'status' => 'published',
        ]);

        LawTranslation::create([
            'law_id' => $law->id,
            'language_code' => 'en',
            'title' => 'The Field of Play',
            'subtitle' => null,
            'description_text' => null,
        ]);

        $node = ContentNode::create([
            'law_id' => $law->id,
            'node_type' => 'section',
            'sort_order' => 1,
            'is_published' => true,
        ]);

        ContentNodeTranslation::create([
            'content_node_id' => $node->id,
            'language_code' => 'en',
            'title' => 'Field surface',
            'body_html' => null,
            'status' => 'published',
        ]);

        $this->get('/laws/law-1-the-field-of-play?lang=en')
            ->assertOk()
            ->assertSee('<meta name="description"', false)
            ->assertSee('<link rel="canonical" href="'.url('/laws/law-1-the-field-of-play').'?lang=en">', false)
            ->assertSee('<meta property="og:type" content="article">', false)
            ->assertSee('<script type="application/ld+json">', false);
    }

    public function test_sitemap_lists_published_public_laws_and_excludes_drafts(): void
    {
        $edition = Edition::create([
            'name' => '2026/27',
            'code' => '2026-27',
            'year_start' => 2026,
            'year_end' => 2027,
            'status' => 'published',
            'is_active' => true,
        ]);

        Law::create([
            'edition_id' => $edition->id,
            'law_number' => '1',
            'slug' => 'law-1-the-field-of-play',
            'sort_order' => 1,
            'status' => 'published',
        ]);

        Law::create([
            'edition_id' => $edition->id,
            'law_number' => '2',
            'slug' => 'law-2-the-ball',
            'sort_order' => 2,
            'status' => 'draft',
        ]);

        $this->get('/sitemap.xml')
            ->assertOk()
            ->assertHeader('content-type', 'application/xml; charset=UTF-8')
            ->assertSee(url('/laws/law-1-the-field-of-play').'?lang=id', false)
            ->assertSee(url('/laws/law-1-the-field-of-play').'?lang=en', false)
            ->assertDontSee('law-2-the-ball');
    }

    public function test_login_page_is_not_indexable(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false);
    }

    public function test_google_site_verification_meta_is_rendered_when_configured(): void
    {
        config()->set('services.google.site_verification', 'search-console-token');

        $this->get('/login')
            ->assertOk()
            ->assertSee('<meta name="google-site-verification" content="search-console-token" />', false);
    }

    public function test_umami_tracker_is_rendered_on_public_pages_when_configured(): void
    {
        config()->set('services.umami.script_url', 'https://analytics.example.com/script.js');
        config()->set('services.umami.website_id', 'website-id');

        $this->get('/')
            ->assertOk()
            ->assertSee(
                '<script defer src="https://analytics.example.com/script.js" data-website-id="website-id"></script>',
                false,
            );
    }

    public function test_umami_tracker_is_not_rendered_without_a_website_id(): void
    {
        config()->set('services.umami.website_id', null);

        $this->get('/login')
            ->assertOk()
            ->assertDontSee('cloud.umami.is/script.js');
    }

    public function test_umami_tracker_is_not_rendered_on_the_login_page(): void
    {
        config()->set('services.umami.website_id', 'website-id');

        $this->get('/login')
            ->assertOk()
            ->assertDontSee('data-website-id');
    }

    public function test_search_page_is_not_indexable_but_links_can_be_followed(): void
    {
        $this->get('/search')
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex, follow">', false);
    }

    public function test_robots_file_blocks_admin_and_jump_routes(): void
    {
        $robots = file_get_contents(public_path('robots.txt'));

        $this->assertStringContainsString("Disallow: /lotg/admin/\n", $robots);
        $this->assertStringContainsString("Disallow: /lotg/laws/jump\n", $robots);
        $this->assertStringNotContainsString('Disallow: /lotg/search', $robots);
        $this->assertStringContainsString('Sitemap: /lotg/sitemap.xml', $robots);
    }
}
