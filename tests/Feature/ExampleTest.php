<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_the_application_redirects_to_the_login_page(): void
    {
        $response = $this->get('/');

        // Halaman awal memang mengarahkan ke login, bukan menampilkan konten.
        $response->assertRedirect(route('login'));
    }
}
