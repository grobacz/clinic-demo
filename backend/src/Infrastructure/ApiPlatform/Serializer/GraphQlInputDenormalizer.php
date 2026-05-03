<?php

declare(strict_types=1);

namespace App\Infrastructure\ApiPlatform\Serializer;

use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;

/**
 * Handles denormalization of GraphQL input DTOs.
 *
 * API Platform's ItemNormalizer tries to resolve the `id` field as an IRI,
 * which fails for input DTOs that use `id` as a plain identifier field.
 * This normalizer intercepts GraphQL denormalization when an input class
 * is configured and delegates to ObjectNormalizer to avoid IRI resolution.
 */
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
