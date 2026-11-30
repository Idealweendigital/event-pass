<?php

test('the application sends guests to the sign-in page', function () {
    $response = $this->get('/');

    $response->assertRedirect(route('login'));
});
