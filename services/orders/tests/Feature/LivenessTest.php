<?php

it('responde 200 cuando Laravel está en ejecución', function () {
    $this->get('/up')->assertOk();
});
