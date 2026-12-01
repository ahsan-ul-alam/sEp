<?php

test('the application root sends guests to the login page', function () {
    $this->get('/')->assertRedirect('/dashboard');
    $this->get('/dashboard')->assertRedirect(route('login'));
    $this->get(route('login'))->assertOk();
});
