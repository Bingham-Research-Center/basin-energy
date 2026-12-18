<?php

namespace Tests\Feature\Frontend;

use Tests\TestCase;

/**
 * Class HomeTest.
 */
class HomeTest extends TestCase
{
    /** @test */
    public function the_home_page_exists()
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('href="mailto:support@basinenergy.info"', false)
            ->assertSee('<span>support@basinenergy.info</span>', false)
            ->assertSee(
                'href="'.route('frontend.index').'"><i class="fa fa-globe mr-2"></i>BasinEnergy.info</a>',
                false
            )
            ->assertDontSee('support@gmail.com');
    }
}
