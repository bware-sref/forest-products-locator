<?php

use App\Enums\UserRoles;

test('guests are redirected to the login page', function () {
    $this->get('/admin')->assertRedirect('/admin/login');
});

test('users with a role can visit the dashboard', function () {
    $this->actingAs(filamentUser(role: UserRoles::EDITOR))->get('/admin')->assertOk();
});
