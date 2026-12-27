<?php

declare(strict_types=1);

use Lakeview\Sdk\LakeviewException;
use Lakeview\Sdk\Tests\Support\OpenApiSpec;

/**
 * Every error code the spec lists needs a row in the SDK's table of codes. A code without
 * one reaches callers as the kind `unknown`, which no caller can tell from another, and
 * nothing else fails when Lakeview adds a code.
 */
it('maps exactly the error codes the spec lists', function (): void {
    $specCodes = OpenApiSpec::node([
        'components', 'schemas', 'ApiError', 'properties', 'errors', 'items', 'properties', 'code',
    ])['enum'];

    $tableCodes = array_keys((new ReflectionClassConstant(LakeviewException::class, 'CATEGORIES'))->getValue());

    expect(array_values(array_diff($specCodes, $tableCodes)))->toBe([], 'Spec error codes with no row in the table of codes.')
        ->and(array_values(array_diff($tableCodes, $specCodes)))->toBe([], 'Rows of the table for codes the spec does not list.');
});
