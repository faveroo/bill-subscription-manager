<?php

test('login page returns a successful response', function () {
    $this->withoutVite()->get(route('login'))->assertOk();
});
