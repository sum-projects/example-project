<?php declare(strict_types=1);

namespace App;

use App\Shared\Infrastructure\Bus\DependencyInjection\BusWiring;
use App\Shared\Infrastructure\Messaging\DependencyInjection\MessagingWiring;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

final class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    /**
     * Restricts APP_ENV to these values. Declaring them up front also keeps the
     * generated config/reference.php identical whichever environment compiled last.
     *
     * @return list<string>
     */
    private function getAllowedEnvs(): array
    {
        return ['prod', 'dev', 'test'];
    }

    /**
     * What every module relies on and none configures: the bus a handler joins by its marker
     * interface and the registry of integration event names.
     */
    #[\Override]
    protected function build(ContainerBuilder $container): void
    {
        BusWiring::register($container);
        MessagingWiring::register($container);
    }
}
