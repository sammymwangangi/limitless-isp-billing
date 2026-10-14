<?php

test('central hosts serve the landing page with workspace registration links', function () {
    foreach (config('tenancy.central_domains') as $domain) {
        $this->get('http://'.$domain.'/')
            ->assertOk()
            ->assertSee('Fastnet ISP Billing')
            ->assertSee('Pre-launch development')
            ->assertSee('href="/register"', false);
    }
});

test('tenant root retains its tenant middleware and dashboard redirect', function () {
    $route = app('router')->getRoutes()->match(
        \Illuminate\Http\Request::create('http://example.'.config('platform.domain').'/')
    );

    expect($route->gatherMiddleware())
        ->toContain(\Stancl\Tenancy\Middleware\InitializeTenancyBySubdomain::class);
    expect(($route->getAction('uses'))()->getTargetUrl())->toEndWith('/admin');
});
