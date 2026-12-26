<?php
/**
 * Rebuild tests/fixtures/engine.json from tests/cases.txt: php tests/build-fixtures.php
 *
 * The expected values come from cases.txt; only the syntax trees are generated.
 *
 * @package WebberZone_Calculated_Fields
 */

require __DIR__ . '/fixtures-lib.php';

file_put_contents( __DIR__ . '/fixtures/engine.json', wzcf_fixture_json() );
echo "Wrote tests/fixtures/engine.json\n";
