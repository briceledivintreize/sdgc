<?php

declare(strict_types=1);

arch('aucune fonction de débogage oubliée')
    ->expect(['dd', 'dump', 'ddd', 'var_dump', 'print_r', 'ray', 'die', 'exit'])
    ->not->toBeUsed();

arch('typage strict partout dans app/')
    ->expect('App')
    ->toUseStrictTypes();

arch('pas de fonctions dangereuses')
    ->expect(['eval', 'exec', 'shell_exec', 'system', 'passthru', 'proc_open', 'popen', 'unserialize', 'md5', 'sha1', 'rand', 'mt_rand', 'uniqid'])
    ->not->toBeUsed();

arch('les objets valeur de Support sont immuables')
    ->expect('App\Support\Money')
    ->classes()
    ->toBeReadonly()
    ->ignoring('App\Support\Money\CurrencyMismatch');
