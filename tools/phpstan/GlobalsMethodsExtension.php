<?php

declare(strict_types=1);

namespace BgaTools\PHPStan;

use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Reflection\MethodsClassReflectionExtension;
use PHPStan\Type\ArrayType;
use PHPStan\Type\BooleanType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\MixedType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;

/** Declares the accessors Core\Globals::__callStatic() builds from its $variables map. */
final class GlobalsMethodsExtension implements MethodsClassReflectionExtension
{
    public function hasMethod(ClassReflection $classReflection, string $methodName): bool
    {
        return $this->resolve($classReflection, $methodName) !== null;
    }

    public function getMethod(ClassReflection $classReflection, string $methodName): MethodReflection
    {
        [$op, $cast] = $this->resolve($classReflection, $methodName);
        $type = $this->typeOf($cast);

        return new GlobalsMethodReflection($classReflection, $methodName, match ($op) {
            'get' => [],
            'set' => [new GlobalsParameter('value', $type, false)],
            'inc' => [new GlobalsParameter('n', new IntegerType(), true)],
        }, $type);
    }

    /** @return array{0: 'get'|'set'|'inc', 1: string}|null */
    private function resolve(ClassReflection $classReflection, string $methodName): ?array
    {
        if (!str_ends_with($classReflection->getName(), '\\Core\\Globals')
            || !preg_match('/^(get|set|inc)([A-Z].*)$/', $methodName, $m)) {
            return null;
        }
        $variables = $classReflection->getNativeReflection()->getProperty('variables')->getDefaultValue();
        $cast = $variables[lcfirst($m[2])] ?? null;
        if ($cast === null || ($m[1] === 'inc' && $cast !== 'int')) {
            return null;
        }

        return [$m[1], $cast];
    }

    private function typeOf(string $cast): Type
    {
        return match ($cast) {
            'int' => new IntegerType(),
            'bool' => new BooleanType(),
            'str' => new StringType(),
            default => new ArrayType(new MixedType(), new MixedType()),
        };
    }
}
