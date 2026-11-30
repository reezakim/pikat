<?php

it('menjawab health check', function () {
    $this->get('/up')->assertOk();
});
