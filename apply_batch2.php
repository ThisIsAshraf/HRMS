<?php

// 1. Fix PHPStan docblock in SystemSettingsService.php
$sysSvc = file_get_contents('app/Domains/Administration/Services/SystemSettingsService.php');
$sysSvc = str_replace(
    '     * @param  array<string, mixed>  $pairs',
    "     * @param  array<string, mixed>  \$pairs\n     * @param  array<int, string>  \$encryptedKeys",
    $sysSvc
);
file_put_contents('app/Domains/Administration/Services/SystemSettingsService.php', $sysSvc);

// 2. Expand ReportingService with all 10 datasets, custom column filtering, entity filtering & Excel export
cat('app/Domains/Reporting/Services/ReportingService.php');
