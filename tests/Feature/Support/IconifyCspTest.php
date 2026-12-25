<?php

declare(strict_types=1);

it('allows icons the build left out to load from the iconify api', function () {
    $policy = (string) $this->get(route('login'))->headers->get('Content-Security-Policy');

    expect($policy)->toMatch('/connect-src [^;]*api\.iconify\.design( |;)/');
});
