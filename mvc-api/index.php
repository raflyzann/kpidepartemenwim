<?php
/**
 * KPI DEPARTEMEN WAHDAH ISLAMIYAH — MVC API
 * Entry point / front controller.
 *
 * Deploy: upload folder mvc-api/ ke public_html/kpi-api/
 * lalu arahkan API_URL di index.html ke https://domainanda.com/kpi-api/
 */

declare(strict_types=1);

require_once __DIR__ . '/app/Core/Autoloader.php';

\App\Core\Autoloader::register();
(new \App\Core\App())->run();
