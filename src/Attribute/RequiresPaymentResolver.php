<?php

declare(strict_types=1);

namespace X402\Bundle\Attribute;

final class RequiresPaymentResolver
{
    /**
     * @return list<RequiresPayment>
     */
    public static function resolve(\ReflectionFunctionAbstract $reflection): array
    {
        $methodAttributes = $reflection->getAttributes(RequiresPayment::class);
        $classAttributes = $reflection instanceof \ReflectionMethod
            ? $reflection->getDeclaringClass()->getAttributes(RequiresPayment::class)
            : [];

        $methods = array_map(
            static fn (\ReflectionAttribute $attribute): RequiresPayment => $attribute->newInstance(),
            $methodAttributes,
        );
        $classes = array_map(
            static fn (\ReflectionAttribute $attribute): RequiresPayment => $attribute->newInstance(),
            $classAttributes,
        );

        if ($classes === []) {
            return $methods;
        }

        if ($methods === []) {
            return $classes;
        }

        if (\count($classes) === 1) {
            return array_map(
                static fn (RequiresPayment $method): RequiresPayment => self::merge($classes[0], $method),
                $methods,
            );
        }

        if (\count($methods) === 1) {
            return array_map(
                static fn (RequiresPayment $class): RequiresPayment => self::merge($class, $methods[0]),
                $classes,
            );
        }

        if (\count($classes) === \count($methods)) {
            $merged = [];
            foreach ($classes as $index => $class) {
                $merged[] = self::merge($class, $methods[$index]);
            }

            return $merged;
        }

        // With incompatible option counts there is no safe way to infer
        // which class option a method option should override. Method options
        // therefore replace class options, preserving the explicit method
        // declaration.
        return $methods;
    }

    public static function merge(RequiresPayment $class, RequiresPayment $method): RequiresPayment
    {
        return new RequiresPayment(
            amount: $method->amount ?? $class->amount,
            asset: $method->asset ?? $class->asset,
            network: $method->network ?? $class->network,
            payTo: $method->payTo ?? $class->payTo,
            description: $method->description ?? $class->description,
            settle: $method->settle ?? $class->settle,
            maxTimeoutSeconds: $method->maxTimeoutSeconds ?? $class->maxTimeoutSeconds,
            assetName: $method->assetName ?? $class->assetName,
            assetVersion: $method->assetVersion ?? $class->assetVersion,
            mimeType: $method->mimeType ?? $class->mimeType,
        );
    }
}
