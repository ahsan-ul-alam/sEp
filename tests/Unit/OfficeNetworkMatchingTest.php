<?php

use App\Services\OfficeNetworkService;

beforeEach(fn () => $this->networks = new OfficeNetworkService);

test('single IPv4 and IPv6 addresses normalize to host routes', function () {
    expect($this->networks->normalize('203.0.113.10'))->toBe(['cidr' => '203.0.113.10/32', 'version' => 4])
        ->and($this->networks->normalize('2001:0db8:0000::0001'))->toBe(['cidr' => '2001:db8::1/128', 'version' => 6]);
});

test('CIDR ranges normalize to their network address', function () {
    expect($this->networks->normalize('203.0.113.77/28'))->toBe(['cidr' => '203.0.113.64/28', 'version' => 4])
        ->and($this->networks->normalize('2001:db8:abcd:12::5/48'))->toBe(['cidr' => '2001:db8:abcd::/48', 'version' => 6]);
});

test('invalid addresses and overly broad ranges are rejected', function (string $value) {
    expect($this->networks->normalize($value))->toBeNull();
})->with([
    'garbage' => 'not-an-ip',
    'octet out of range' => '203.0.113.300',
    'prefix too long' => '203.0.113.0/33',
    'prefix too broad (v4)' => '10.0.0.0/4',
    'whole internet' => '0.0.0.0/0',
    'prefix too broad (v6)' => '2001:db8::/8',
    'non numeric prefix' => '203.0.113.0/abc',
    'empty' => '',
]);

test('IPv4 CIDR matching includes boundaries and excludes neighbours', function () {
    expect($this->networks->matches('203.0.113.64', '203.0.113.64/28'))->toBeTrue()
        ->and($this->networks->matches('203.0.113.79', '203.0.113.64/28'))->toBeTrue()
        ->and($this->networks->matches('203.0.113.80', '203.0.113.64/28'))->toBeFalse()
        ->and($this->networks->matches('203.0.113.10', '203.0.113.10/32'))->toBeTrue()
        ->and($this->networks->matches('203.0.113.11', '203.0.113.10/32'))->toBeFalse();
});

test('IPv6 CIDR matching works and never cross-matches IPv4', function () {
    expect($this->networks->matches('2001:db8:abcd:ffff::1', '2001:db8:abcd::/48'))->toBeTrue()
        ->and($this->networks->matches('2001:db8:abce::1', '2001:db8:abcd::/48'))->toBeFalse()
        ->and($this->networks->matches('203.0.113.10', '2001:db8:abcd::/48'))->toBeFalse()
        ->and($this->networks->matches(null, '203.0.113.10/32'))->toBeFalse()
        ->and($this->networks->matches('bogus', '203.0.113.10/32'))->toBeFalse();
});
