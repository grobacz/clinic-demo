# API Platform GraphQL Input DTO Denormalization Limitation

## Problem

When using API Platform's GraphQL mutations with custom input DTOs that contain an `id` field, denormalization fails with the following error:

```
Internal server error: No resource associated to "/api/.well-known/genid/..."
```

This occurs because API Platform's `ItemNormalizer::denormalize()` incorrectly treats the `id` field as an IRI reference and attempts to resolve it through the `IriConverter`.

## Root Cause

The denormalization chain for GraphQL mutations is:

1. `DenormalizeProvider::provide()` calls the serializer's `denormalize()` method with the input data, target class (e.g., `BookAppointmentInput::class`), and format `'graphql'`.

2. `AbstractItemNormalizer::supportsDenormalization()` returns `true` when `$context['input']['class'] === $type`, meaning it claims to handle input DTO denormalization.

3. `ItemNormalizer::denormalize()` (the GraphQL-specific subclass) runs **before** the parent's input DTO delegation logic. It checks:

```php
if (isset($data['id']) && !isset($context[self::OBJECT_TO_POPULATE])) {
    if (isset($context['resource_class'])) {
        if ($this->updateObjectToPopulate($data, $context)) {
            unset($data['id']);
        }
    }
}
```

4. Since the input DTO has an `id` field (a plain identifier, not an IRI) and `OBJECT_TO_POPULATE` is not set, it calls `updateObjectToPopulate()`.

5. `updateObjectToPopulate()` tries to resolve `$data['id']` as an IRI via `IriConverter::getResourceFromIri()`. When the raw UUID doesn't match any route, it falls back to generating a skolem IRI (`/api/.well-known/genid/...`).

6. The skolem IRI route has no `_api_resource_class` parameter, so `getResourceFromIri()` throws:
   ```
   InvalidArgumentException: No resource associated to "/api/.well-known/genid/..."
   ```

### Why This Happens

`ItemNormalizer` was designed for **API resource entities** where `id` represents an IRI for an existing object to update. It runs before `AbstractItemNormalizer::denormalize()` can delegate to `ObjectNormalizer` for input DTOs. The `id` field in input DTOs is just a plain constructor parameter, not an IRI reference.

## Workaround

Create a custom denormalizer that intercepts GraphQL input DTO denormalization and delegates directly to `ObjectNormalizer`, bypassing the broken `updateObjectToPopulate` logic.

### Implementation

```php
// src/Infrastructure/ApiPlatform/Serializer/GraphQlInputDenormalizer.php
<?php

declare(strict_types=1);

namespace App\Infrastructure\ApiPlatform\Serializer;

use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;

final class GraphQlInputDenormalizer implements DenormalizerInterface
{
    public function __construct(
        private readonly ObjectNormalizer $objectNormalizer,
    ) {
    }

    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): mixed
    {
        $input = $context['input'] ?? null;
        $inputClass = is_array($input) ? ($input['class'] ?? null) : $input;

        if (is_string($inputClass)) {
            return $this->objectNormalizer->denormalize($data, $inputClass, $format, $context);
        }

        return $this->objectNormalizer->denormalize($data, $type, $format, $context);
    }

    public function supportsDenormalization(mixed $data, string $type, ?string $format = null, array $context = []): bool
    {
        if ($format !== 'graphql') {
            return false;
        }

        $input = $context['input'] ?? null;
        $inputClass = is_array($input) ? ($input['class'] ?? null) : $input;

        return $inputClass !== null;
    }

    public function getSupportedTypes(?string $format): array
    {
        return ['object' => false];
    }
}
```

### Registration

Register the normalizer in `config/services.yaml` with a priority higher than `ItemNormalizer` (priority `-895`):

```yaml
services:
    App\Infrastructure\ApiPlatform\Serializer\GraphQlInputDenormalizer:
        arguments:
            $objectNormalizer: '@serializer.normalizer.object'
        tags:
            - { name: 'serializer.normalizer', priority: 64 }
```

### How It Works

1. `supportsDenormalization()` returns `true` only for GraphQL format when an input class is configured in the context.
2. `denormalize()` extracts the input class from `$context['input']['class']` and delegates directly to `ObjectNormalizer`.
3. This bypasses `ItemNormalizer` entirely for input DTOs, avoiding the IRI resolution logic.
4. The priority of `64` ensures it runs before `ItemNormalizer` (priority `-895`) but after built-in normalizers like `UnwrappingDenormalizer` (priority `1000`).

## Alternative Approaches

### Rename the `id` Field

If you control the input DTO schema, rename `id` to something else (e.g., `appointmentId`, `entityId`). The `ItemNormalizer` only triggers on `$data['id']`, so a different field name avoids the code path entirely.

**Trade-off**: Changes the GraphQL API schema, requiring frontend updates.

### Decorate the GraphQL ItemNormalizer

Create a custom normalizer that extends `ApiPlatform\GraphQl\Serializer\ItemNormalizer` and overrides `supportsDenormalization()` to return `false` for input DTOs:

```php
public function supportsDenormalization(mixed $data, string $type, ?string $format = null, array $context = []): bool
{
    if (($context['input']['class'] ?? null) === $type) {
        return false;
    }
    return self::FORMAT === $format && parent::supportsDenormalization($data, $type, $format, $context);
}
```

**Trade-off**: Requires replacing the core service definition, which is more invasive.

## When This Matters

This limitation affects any GraphQL mutation that:
- Uses a custom input DTO class (via `input: SomeInputClass::class`)
- Has an `id` field in the input DTO
- Is processed through API Platform's GraphQL pipeline

It does **not** affect:
- REST API endpoints (different serialization path)
- GraphQL queries (no input denormalization)
- Mutations using `input: false` (no deserialization)
- Input DTOs without an `id` field

## References

- API Platform `ItemNormalizer::denormalize()`: `vendor/api-platform/core/src/Serializer/ItemNormalizer.php:55-76`
- API Platform `DenormalizeProvider`: `vendor/api-platform/core/src/GraphQl/State/Provider/DenormalizeProvider.php`
- Symfony `ObjectNormalizer`: `vendor/symfony/serializer/Normalizer/ObjectNormalizer.php`
