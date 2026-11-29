<?php

declare(strict_types=1);

namespace App\Modules\IdentityAccess\Contracts;

interface UserDirectory
{
    /**
     * @param  list<string>  $userIds
     * @return array<string, string> identifiant => nom affiché
     */
    public function names(array $userIds): array;
}
