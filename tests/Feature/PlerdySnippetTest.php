<?php

test('the shared page shell includes the plerdy snippet', function (string $uri) {
    $this->get($uri)
        ->assertOk()
        ->assertSee('data-plerdy_code', false)
        ->assertSee('83871340b03d9d1f48c0fd7d3cfc87ea', false)
        ->assertSee('https://a.plerdy.com/public/js/click/main.js', false)
        ->assertSee('w._suid=84391', false);
})->with([
    'home' => '/',
    'login' => '/login',
]);
