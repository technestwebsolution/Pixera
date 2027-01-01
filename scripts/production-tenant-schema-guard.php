<?php

return static function (string $previous, string $requested, bool $hasTenants, bool $approved): bool {
    return $requested === '4' && ($previous === '4' || ($previous === '' && ! $hasTenants && $approved));
};
