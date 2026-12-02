<?php

declare(strict_types=1);

namespace Datamints\Analytics\ContentContext;

interface ContentContextResolverInterface
{
    public function supports(string $pluginNamespace): bool;

    public function resolveLabel(string $pluginNamespace, string $identifier): ?string;
}
