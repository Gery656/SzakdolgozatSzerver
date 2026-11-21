<?php

namespace Tests\Feature\Api;

use PHPUnit\Framework\Attributes\DataProvider;

class AuthenticationRequiredTest extends ApiTestCase
{
    public static function protectedRoutes(): array
    {
        return [
            'logout' => ['DELETE', '/api/logout'],
            'logout all' => ['DELETE', '/api/logout/all'],
            'user' => ['GET', '/api/user'],
            'mandatory catalogs' => ['GET', '/api/user/mandatory/catalogs'],
            'resources' => ['GET', '/api/resources'],
            'events index' => ['GET', '/api/events'],
            'events store' => ['POST', '/api/events/create'],
            'events show' => ['GET', '/api/events/1'],
            'events update' => ['POST', '/api/events/1'],
            'events destroy' => ['DELETE', '/api/events/1'],
            'catalogs index' => ['GET', '/api/events/1/catalogs'],
            'catalogs store' => ['POST', '/api/events/1/catalogs/create'],
            'catalogs show' => ['GET', '/api/events/1/catalogs/1'],
            'catalogs update' => ['POST', '/api/events/1/catalogs/1'],
            'catalogs destroy' => ['DELETE', '/api/events/1/catalogs/1'],
            'catalogs extend' => ['POST', '/api/events/1/catalogs/1/extend'],
            'catalogs add by email' => ['POST', '/api/events/1/catalogs/1/addUserViaEmail'],
            'catalogs add by identifier' => ['POST', '/api/events/1/catalogs/1/addUserViaIdentifier'],
            'devices index' => ['GET', '/api/bluetoothDevices'],
            'devices store' => ['POST', '/api/bluetoothDevices'],
            'devices show' => ['GET', '/api/bluetoothDevices/1'],
            'devices update' => ['POST', '/api/bluetoothDevices/1'],
            'devices destroy' => ['DELETE', '/api/bluetoothDevices/1'],
            'mandatory index' => ['GET', '/api/events/1/mandatory'],
            'mandatory by email' => ['POST', '/api/events/1/mandatory/email'],
            'mandatory by identifier' => ['POST', '/api/events/1/mandatory/identifier'],
            'mandatory destroy' => ['DELETE', '/api/events/1/mandatory'],
            'signup' => ['POST', '/api/signup'],
            'signup bluetooth' => ['POST', '/api/signup/bluetooth'],
        ];
    }

    #[DataProvider('protectedRoutes')]
    public function test_protected_route_rejects_unauthenticated_request(string $method, string $uri): void
    {
        $this->json($method, $uri)->assertUnauthorized();
    }
}
