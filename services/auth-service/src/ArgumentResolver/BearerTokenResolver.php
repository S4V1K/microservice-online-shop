<?php

namespace App\ArgumentResolver;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use App\Exception\InvalidTokenException;
use Symfony\Component\HttpKernel\Attribute\AsTargetedValueResolver;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;

#[AsTargetedValueResolver]
final class BearerTokenResolver implements ValueResolverInterface
{
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        $header = $request->headers->get('Authorization');

        if (null === $header || 1 !== preg_match('/^Bearer\s+(\S+)$/i', trim($header), $m)) {
            throw new InvalidTokenException();
        }

        return [$m[1]];
    }
}
