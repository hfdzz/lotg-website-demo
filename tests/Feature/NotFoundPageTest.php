<?php

namespace Tests\Feature;

use Tests\TestCase;

class NotFoundPageTest extends TestCase
{
    public function test_missing_football_page_links_to_football_home(): void
    {
        $this->get('/missing/football/page?lang=en')
            ->assertNotFound()
            ->assertSeeText('Page not found')
            ->assertSee('href="'.route('laws.index', ['lang' => 'en']).'"', false);
    }

    public function test_missing_futsal_page_links_to_futsal_home(): void
    {
        $this->get('/futsal/missing/page?lang=id')
            ->assertNotFound()
            ->assertSeeText('Halaman tidak ditemukan')
            ->assertSee('href="'.route('futsal.laws.index', ['lang' => 'id']).'"', false);
    }
}
