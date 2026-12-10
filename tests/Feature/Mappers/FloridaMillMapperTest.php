<?php

use App\Mappers\FloridaMillMapper;

// what the mapper makes of one spreadsheet row with these addresses
function floridaAddresses(?string $physical, ?string $mailing = null): array
{
    $mill = (new FloridaMillMapper)->map(['properties' => [
        'Company Name' => 'Example Pine Shavings',
        'Physical Address' => $physical,
        'Mailing Address' => $mailing,
    ]]);

    return collect($mill)->only([
        'physical_address', 'physical_city', 'physical_state', 'physical_zip',
        'mailing_address', 'mailing_city', 'mailing_state', 'mailing_zip',
        'raw_physical_address', 'raw_mailing_address',
    ])->all();
}

describe('addresses', function () {
    test('a comma before the city splits the address', function (string $address, string $street, string $city, string $zip) {
        expect(floridaAddresses($address))->toMatchArray([
            'physical_address' => $street,
            'physical_city' => $city,
            'physical_state' => 'FL',
            'physical_zip' => $zip,
        ]);
    })->with([
        'commas both sides' => ['100 Example Road, Pine Hollow, FL 32000', '100 Example Road', 'Pine Hollow', '32000'],
        'no comma after the city' => ['100 Example Road, Pine Hollow  FL  32000', '100 Example Road', 'Pine Hollow', '32000'],
        'stray spaces around commas' => ['100 Example Road,  Pine Hollow ,FL 32000', '100 Example Road', 'Pine Hollow', '32000'],
        'ZIP+4' => ['100 Example Road, Pine Hollow, FL 32000-1234', '100 Example Road', 'Pine Hollow', '32000-1234'],
        'a suite in the street' => ['100 Example Ave S #240, Pine Hollow, FL 32000', '100 Example Ave S #240', 'Pine Hollow', '32000'],
    ]);

    test('without a comma, the city starts where the street can end', function (string $address, string $street, string $city) {
        expect(floridaAddresses($address))->toMatchArray([
            'physical_address' => $street,
            'physical_city' => $city,
            'physical_zip' => '32000',
        ]);
    })->with([
        'street type' => ['100 Example Street Pine Hollow FL 32000', '100 Example Street', 'Pine Hollow'],
        'abbreviated, with a period' => ['100 Example St. Pine Hollow, FL 32000', '100 Example St.', 'Pine Hollow'],
        'a direction after it' => ['100 Example Dr. NW  Pine Hollow, FL 32000', '100 Example Dr. NW', 'Pine Hollow'],
        'the first street type wins' => ['100 County Line Road Pine Hollow FL 32000', '100 County Line Road', 'Pine Hollow'],
        'numbered road' => ['100 NE State Rd 65 Pine Hollow FL 32000', '100 NE State Rd 65', 'Pine Hollow'],
        'hyphenated route' => ['100 US-301 Pine Hollow FL 32000', '100 US-301', 'Pine Hollow'],
        'route with a letter' => ['100 NW CR 200A Pine Hollow FL 32000', '100 NW CR 200A', 'Pine Hollow'],
        'PO box' => ['P.O. Box 100 Pine Hollow, FL 32000', 'P.O. Box 100', 'Pine Hollow'],
        'PO drawer' => ['PO Drawer A  Pine Hollow, FL 32000', 'PO Drawer A', 'Pine Hollow'],
        'a city starting with St.' => ['100 Example St St. Pine, FL 32000', '100 Example St', 'St. Pine'],
        'a direction after a comma' => ['100 US Hwy 27, S Pine Hollow FL 32000', '100 US Hwy 27 S', 'Pine Hollow'],
    ]);

    test('when the street\'s end is unclear, only the state and zip are taken', function (string $address) {
        expect(floridaAddresses($address))->toMatchArray([
            'physical_address' => $address,
            'physical_state' => 'FL',
            'physical_zip' => '32000',
        ])->not->toHaveKey('physical_city');
    })->with([
        'no street type' => ['100 Example Link Pine Hollow FL 32000'],
        'a full-word direction' => ['100 US 27 East Pine Hollow, FL 32000'],
        'too many words left' => ['100 Example Road Pine Hollow Oak Ridge FL 32000'],
        'no house number' => ['Example Road Pine Hollow FL 32000'],
    ]);

    test('the addresses as written are kept', function () {
        expect(floridaAddresses('SAME', '100 Example Street Pine Hollow FL 32000'))->toMatchArray([
            'raw_physical_address' => '100 Example Street Pine Hollow FL 32000',
            'raw_mailing_address' => '100 Example Street Pine Hollow FL 32000',
        ]);
    });

    test('an address that doesn\'t end in a state and zip stays whole', function () {
        expect(floridaAddresses('100 Example Road, Pine Hollow'))->not->toHaveKey('physical_city')->toMatchArray([
            'physical_address' => '100 Example Road, Pine Hollow',
            'physical_state' => 'FL',
        ]);
    });

    test('a mailing address in another state keeps its state', function () {
        expect(floridaAddresses('100 Example Road, Pine Hollow, FL 32000', '200 Example Way, Suite 10, Oak Ridge, GA 30000'))->toMatchArray([
            'mailing_address' => '200 Example Way, Suite 10',
            'mailing_city' => 'Oak Ridge',
            'mailing_state' => 'GA',
            'mailing_zip' => '30000',
        ]);
    });

    test('a physical address in another state stays whole', function () {
        expect(floridaAddresses('100 Example Road, Oak Ridge, GA 30000'))->not->toHaveKeys(['physical_city', 'physical_zip'])->toMatchArray([
            'physical_address' => '100 Example Road, Oak Ridge, GA 30000',
            'physical_state' => 'FL',
        ]);
    });

    test('SAME takes the mailing address, split the same way', function () {
        expect(floridaAddresses('SAME', '100 Example Road, Pine Hollow, FL 32000'))->toMatchArray([
            'physical_address' => '100 Example Road',
            'physical_city' => 'Pine Hollow',
            'physical_zip' => '32000',
            'mailing_address' => '100 Example Road',
            'mailing_city' => 'Pine Hollow',
        ]);
    });
});
