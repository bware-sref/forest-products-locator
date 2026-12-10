<?php

namespace App\Mappers;

/**
 * Maps features from Florida's mill data.
 *
 * Source: State-supplied CSV → XLSX (no ArcGIS site known)
 * Records: 58 (replaces 59 historical FL records)
 *
 * FL is a file-based source, but since we store the GeoJSON representation
 * in mill_raw_imports.geojson (produced by the ArcGIS reader or a file
 * reader that normalises to the same structure), the mapper receives the
 * same array shape regardless of source.
 *
 * Notable FL quirks handled here:
 * - Phone and email fields may contain two values separated by ' / '
 * - Physical address may be the string "SAME" (meaning = mailing address)
 * - _x000D_ carriage-return artifacts in phone/fax fields (handled by clean())
 * - Mailing and physical addresses are whole strings ("street City, FL zip"): splitAddress() splits them where
 *   it safely can, and the originals are kept in raw_physical_address and raw_mailing_address
 */
class FloridaMillMapper extends AbstractMillMapper
{
    public function stateAbbreviation(): string
    {
        return 'FL';
    }

    /**
     * Florida's own ID for each mill, stable from one spreadsheet to the next. Stored with each imported row
     * (mill_raw_imports.raw_feature_id), so a later import can tell which new mill replaces which old one.
     */
    public function sourceIdColumn(): string
    {
        return 'ID';
    }

    /**
     * The spreadsheet columns map() reads, so an upload with renamed or missing columns is caught before importing.
     *
     * @return list<string>
     */
    public function expectedColumns(): array
    {
        return [
            'Company Name', 'Latitude dec deg', 'Longitude dec deg', 'County', 'Mill Type', 'Species', 'Mill Size',
            'Contact Name:', 'Contact Phone #', 'Fax #', 'Contact Email Address', 'Mailing Address',
            'Physical Address', 'Website',
        ];
    }

    public function map(array $feature): array
    {
        $props = $feature['properties'] ?? [];

        [$telephone, $telephone2] = $this->splitContactField($props['Contact Phone #'] ?? null);
        [$email, $email2] = $this->splitContactField($props['Contact Email Address'] ?? null);

        $rawPhysical = $this->resolvePhysicalAddress($props);
        $rawMailing = $this->clean($props['Mailing Address'] ?? null);
        $physical = $this->splitAddress($rawPhysical);
        $mailing = $this->splitAddress($rawMailing);
        // a Florida mill whose physical address names another state is a typo or a mix-up: leave that one whole
        if ($physical['state'] !== null && $physical['state'] !== 'FL') {
            $physical = ['address' => $rawPhysical, 'city' => null, 'state' => null, 'zip' => null];
        }

        $extended = $this->buildExtendedAttributes($props);

        return array_filter([
            'mill_name' => $this->clean($props['Company Name'] ?? null),
            'latitude' => $this->latitudeFromProperty($props, 'Latitude dec deg'),
            'longitude' => $this->longitudeFromProperty($props, 'Longitude dec deg'),
            'county_name' => $this->clean($props['County'] ?? null),
            // the addresses as Florida wrote them, before splitting
            'raw_physical_address' => $rawPhysical,
            'raw_mailing_address' => $rawMailing,
            'physical_address' => $physical['address'],
            'physical_city' => $physical['city'],
            'physical_state' => 'FL',
            'physical_zip' => $physical['zip'],
            'mailing_address' => $mailing['address'],
            'mailing_city' => $mailing['city'],
            'mailing_state' => $mailing['state'],
            'mailing_zip' => $mailing['zip'],
            'telephone' => $telephone,
            'telephone_2' => $telephone2,
            'fax' => $this->clean($props['Fax #'] ?? null),
            'email' => $email,
            'email_2' => $email2,
            'web_site' => $this->clean($props['Website'] ?? null),
            'contact_name' => $this->clean($props['Contact Name:'] ?? null),
            'size' => $this->clean($props['Mill Size'] ?? null),
            'type' => $this->mapType($props['Mill Type'] ?? null),
            'species' => $this->mapSpecies($props['Species'] ?? null),
            'extended_attributes' => ! empty($extended) ? $extended : null,
        ], fn ($v) => $v !== null);
    }

    // -------------------------------------------------------------------------

    /**
     * Split a contact field on ' / ' into [primary, secondary|null].
     *
     * @return array{0: string|null, 1: string|null}
     */
    private function splitContactField(?string $raw): array
    {
        $cleaned = $this->clean($raw);

        if ($cleaned === null) {
            return [null, null];
        }

        if (str_contains($cleaned, '/')) {
            $parts = array_map('trim', explode('/', $cleaned, 2));

            return [
                $this->clean($parts[0]) ?: null,
                $this->clean($parts[1]) ?: null,
            ];
        }

        return [$cleaned, null];
    }

    /**
     * Returns the physical address string.
     * If the value is "SAME", returns the mailing address instead.
     */
    private function resolvePhysicalAddress(array $props): ?string
    {
        $physical = $this->clean($props['Physical Address'] ?? null);

        if ($physical !== null && strtoupper($physical) === 'SAME') {
            return $this->clean($props['Mailing Address'] ?? null);
        }

        return $physical;
    }

    /**
     * Street-type words that end a street name ("Road", "St."), how numbered roads are written ("SR 471",
     * "US-301", "Co Rd 737"), and the abbreviated directions and unit numbers that may follow either.
     * Full-word directions ("East") aren't here: they start city names too ("North Port").
     */
    private const string STREET_TYPE = 'Road|Rd|Street|St|Avenue|Ave|Av|Drive|Dr|Lane|Ln|Court|Ct|Trail|Trl|Trace|Trce|Parkway|Pkwy|Boulevard|Blvd|Circle|Cir|Place|Pl|Terrace|Ter|Way|Loop|Pike|Path';

    private const string NUMBERED_ROAD = '(?:SR|CR|US|U\.S\.|FL|Hwy|Highway|Route|Rte|Road|Rd)[\s-]?\d+[A-Z]?';

    private const string DIRECTION = '(?:N|S|E|W|NE|NW|SE|SW|N\.E|N\.W|S\.E|S\.W)\.?';

    private const string UNIT = '(?:#\s?\S+|(?:Suite|Ste|Unit|Apt)\.?\s\S+)';

    /**
     * Split a whole address ("854 NW Guerdon Street, Lake City, FL 32055") into its parts, as far as it can be
     * done safely. The state and zip always come off the end. Then the city:
     *  - set apart by a comma: "854 NW Guerdon Street, Lake City"
     *  - otherwise after the first place a street can end: a street type ("95 Gum Street Fernandina Beach"), a
     *    numbered road ("8007 Highway 27 Havana") or a PO box ("PO Drawer A Lawtey"), with any direction or
     *    unit number that follows ("1228 Flemming Dr. NW Palmdale")
     *  - and only when what's left looks like a city: one to three capitalized words, no digits, no street
     *    types, not starting with a direction ("US 27 East Perry" stays whole: "East Perry" or "Perry"?)
     * When no city is found the address stays whole, so nothing is lost. The original is kept in raw_*_address.
     *
     * @return array{address: string|null, city: string|null, state: string|null, zip: string|null}
     */
    private function splitAddress(?string $address): array
    {
        $whole = ['address' => $address, 'city' => null, 'state' => null, 'zip' => null];
        if ($address === null) {
            return $whole;
        }

        $normalized = preg_replace('/\s+/u', ' ', $address);
        if (! preg_match('/^(?<rest>.*?)[\s,]*\b(?<state>[A-Z]{2})\s+(?<zip>\d{5}(?:-\d{4})?)$/', $normalized, $tail)) {
            return $whole;
        }

        $parts = [...$whole, 'state' => $tail['state'], 'zip' => $tail['zip']];
        $rest = rtrim($tail['rest'], ' ,');

        // "street, City"
        if (preg_match('/^(?<street>.+?\S)\s*,\s*(?<city>[^,]+)$/', $rest, $split) && $this->looksLikeCity($split['city'])) {
            return [...$parts, 'address' => $split['street'], 'city' => trim($split['city'])];
        }

        // "street City": try each place the street could end, first one first
        $words = explode(' ', str_replace(',', '', $rest));
        for ($i = 2; $i < \count($words); $i++) {
            $street = implode(' ', \array_slice($words, 0, $i));
            $city = implode(' ', \array_slice($words, $i));
            if ($this->endsAStreet($street) && $this->looksLikeCity($city)) {
                return [...$parts, 'address' => $street, 'city' => $city];
            }
        }

        return $parts;
    }

    /**
     * Whether a street address can end here: a house number, then a street type or numbered road (plus any
     * direction and unit number), or a PO box with its number.
     */
    private function endsAStreet(string $street): bool
    {
        $tail = '(?:\s'.self::DIRECTION.')?(?:\s'.self::UNIT.')?$/i';

        return (bool) preg_match('/^\d\S*\s(?:.+\s)?(?:(?:'.self::STREET_TYPE.')\.?|'.self::NUMBERED_ROAD.')'.$tail, $street)
            || (bool) preg_match('/^P\.?\s?O\.?\s(?:Box|Drawer)\s\S+$/i', $street);
    }

    private function looksLikeCity(string $city): bool
    {
        $words = explode(' ', trim($city));
        if (\count($words) > 3 || preg_match('/^(?:'.self::DIRECTION.'|North|South|East|West)$/i', $words[0])) {
            return false;
        }

        foreach ($words as $i => $word) {
            // "St." can start a city: St. Cloud
            $saint = $i === 0 && preg_match('/^St\.?$/i', $word);
            if (! preg_match('/^[A-Z][A-Za-z.\'-]*$/', $word)
                || (! $saint && preg_match('/^(?:'.self::STREET_TYPE.')\.?$/i', $word))) {
                return false;
            }
        }

        return true;
    }

    private function mapType(?string $raw): ?string
    {
        $cleaned = $this->clean($raw);

        if ($cleaned === null) {
            return null;
        }

        $crosswalk = [
            'Sawmill' => 'Sawmill',
            'Chip-n-saw' => 'Chip-n-Saw',
            'Chip' => 'Chip Mill',
            'Pulp & Paper' => 'Pulp & Paper',
            'Post' => 'Post & Pole',
            'Pole' => 'Post & Pole',
            'Veneer/Panel' => 'Veneer / Plywood / Panels',
            'Oriented Strand Board' => 'OSB',
            'Pellet' => 'Pellet',
            'Biomass Power Plant' => 'Biomass Power Plant',
            'Firewood' => 'Firewood',
            'Animal Bedding' => 'Animal Bedding',
            'Shavings' => 'Wood Shavings',
            'Mulch' => 'Mulch',
        ];

        $canonical = $crosswalk[$cleaned] ?? null;

        return $canonical !== null ? $this->titleCase($canonical) : null;
    }

    private function mapSpecies(?string $raw): ?string
    {
        $cleaned = $this->clean($raw);

        if ($cleaned === null) {
            return null;
        }

        // Normalise case variations ("softwood", "Softwood Cypress", etc.)
        $lower = strtolower($cleaned);

        // Use inferSpecies for FL's varied free-text species values
        $remainder = null;
        $resolved = $this->inferSpecies($cleaned, $remainder);

        return $this->pipeJoin($resolved);
    }

    private function buildExtendedAttributes(array $props): array
    {
        $extended = [];

        if ($v = $this->clean($props['FIA Unit'] ?? null)) {
            $extended['fia_unit'] = $v;
        }

        if ($v = $this->clean($props['Status'] ?? null)) {
            $extended['status'] = $v;
        }

        return $extended;
    }
}
