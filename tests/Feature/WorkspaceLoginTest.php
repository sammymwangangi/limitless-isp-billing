<?php

test('registration sign in links to the workspace selector', function () {
    $this->get('/register')->assertOk()->assertSee('href="/sign-in"', false);
    $this->get('/sign-in')->assertOk()->assertSee('Workspace subdomain');
});

test('workspace sign in redirects to the configured tenant login', function () {
    config(['platform.domain' => 'fastnetbilling.co.ke', 'app.url' => 'https://fastnetbilling.co.ke']);

    $this->post('/sign-in', ['workspace' => 'acme'])
        ->assertRedirect('https://acme.fastnetbilling.co.ke/admin/login');
});

test('workspace sign in rejects external URLs and reserved subdomains', function () {
    foreach (['https://example.com', '../platform', 'platform', 'acme.example.com'] as $workspace) {
        $this->from('/sign-in')->post('/sign-in', ['workspace' => $workspace])
            ->assertRedirect('/sign-in')->assertSessionHasErrors('workspace');
    }
});
