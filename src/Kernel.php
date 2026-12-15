<?php declare(strict_types=1);

namespace App;

use App\Shared\Infrastructure\Bus\DependencyInjection\BusWiring;
use App\Shared\Infrastructure\Elasticsearch\DependencyInjection\SearchWiring;
use App\Shared\Infrastructure\Messaging\DependencyInjection\MessagingWiring;
use Override;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

final class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    /**
     * @return list<string>
     */
    private function getAllowedEnvs(): array
    {
        return ['prod', 'dev', 'test'];
    }

    #[Override]
    protected function build(ContainerBuilder $container): void
    {
        BusWiring::register($container);
        MessagingWiring::register($container);
        SearchWiring::register($container);
    }
}
