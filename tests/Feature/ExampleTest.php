<?php

it('opens staff sign in', function () {
    $response = $this->get('/');

    $response->assertRedirect('/login');
});
