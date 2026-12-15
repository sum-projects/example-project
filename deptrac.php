<?php declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/*
 * Layer and module rules. Source of truth: docs/03-architecture.md ("Dependency rules").
 *
 * Every directory in src/ other than Shared and Delivery is a module and gets the
 * same layers and rules, so a new module is covered without touching this file.
 */
return static function (ContainerConfigurator $container): void {
    $modules = array_values(array_diff(
        array_map(basename(...), glob(__DIR__.'/src/*', \GLOB_ONLYDIR) ?: []),
        ['Shared', 'Delivery'],
    ));

    // A namespace separator inside a regular expression.
    $sep = '\\\\';
    // The regular expression for "every class in this namespace"; a segment may be a pattern.
    $in = static fn (string ...$segments): string => '#^'.implode($sep, $segments).$sep.'#';
    $classes = static fn (string $regex): array => ['type' => 'classNameRegex', 'value' => $regex];
    $layer = static fn (string $name, string $regex): array => ['name' => $name, 'collectors' => [$classes($regex)]];
    $each = static fn (array $names, string $suffix): array => array_map(static fn (string $name): string => $name.$suffix, $names);

    $sharedKernel = ['SharedDomain', 'SharedApplication'];
    // Vendor code, for the layers that may use it at all.
    $vendor = ['Vendor', 'ValidatorConstraints'];
    // The clients of the backing services (ADR 0018). Only a module's Infrastructure outside Acl
    // and Shared\Infrastructure may name them; every other layer goes through a port or an adapter.
    $clients = ['Doctrine', 'OrmMapping', 'Elasticsearch', 'Redis', 'RabbitMq', 'Messenger'];
    $ormMapping = "#^Doctrine{$sep}ORM{$sep}Mapping{$sep}(Entity|Table|Index|UniqueConstraint|Id|Column|Embeddable|Embedded|Version)$#";

    $layers = [
        $layer('SharedDomain', $in('App', 'Shared', 'Domain')),
        $layer('SharedApplication', $in('App', 'Shared', 'Application')),
        // Telemetry is carved out of Shared\Infrastructure: it alone may name the OpenTelemetry API
        // and SDK, which keeps the ambient, static span context in one place (ADR 0016).
        [
            'name' => 'SharedInfrastructure',
            'collectors' => [[
                'type' => 'bool',
                'must' => [$classes($in('App', 'Shared', 'Infrastructure'))],
                'must_not' => [$classes($in('App', 'Shared', 'Infrastructure', 'Telemetry'))],
            ]],
        ],
        $layer('SharedTelemetry', $in('App', 'Shared', 'Infrastructure', 'Telemetry')),
        // The JSON replies of every HTTP entry point are carved out of Shared\UserInterface, so that a
        // channel of the delivery layer may use them without reaching the technical entry points.
        [
            'name' => 'SharedUserInterface',
            'collectors' => [[
                'type' => 'bool',
                'must' => [$classes($in('App', 'Shared', 'UserInterface'))],
                'must_not' => [$classes($in('App', 'Shared', 'UserInterface', 'Http', 'Response'))],
            ]],
        ],
        $layer('SharedHttpResponse', $in('App', 'Shared', 'UserInterface', 'Http', 'Response')),
        $layer('Delivery', $in('App', 'Delivery')),
        // PostgreSQL. Symfony's bridge to Doctrine counts as Doctrine. The classes of the extension
        // are claimed by name, because Deptrac treats an extension's classes as PHP itself and PHP's
        // classes belong to no layer. The Symfony classes that store in the database through PDO or
        // DBAL without being in a Doctrine namespace are listed one by one.
        // The ORM's mapping attributes are carved out of it: the one part of a vendor that a
        // module's Domain may name (D1, ADR 0036). Only the attributes a column mapping needs are
        // listed; associations stay out, as B2 bars them between modules.
        [
            'name' => 'Doctrine',
            'collectors' => [[
                'type' => 'bool',
                'must' => [$classes("#^(Doctrine|Symfony{$sep}Bridge{$sep}Doctrine|Pdo){$sep}|^(PDO|PDOStatement|PDOException|PDORow)$|^Symfony{$sep}Component{$sep}Cache{$sep}Adapter{$sep}(PdoAdapter|DoctrineDbalAdapter)$|^Symfony{$sep}Component{$sep}HttpFoundation{$sep}Session{$sep}Storage{$sep}Handler{$sep}PdoSessionHandler$#")],
                'must_not' => [$classes($ormMapping)],
            ]],
        ],
        $layer('OrmMapping', $ormMapping),
        // The client and its transport, and the log handlers that write to an index.
        $layer('Elasticsearch', "#^Elastic{$sep}|^Monolog{$sep}Handler{$sep}(ElasticsearchHandler|ElasticaHandler)$|^Symfony{$sep}Bridge{$sep}Monolog{$sep}Handler{$sep}ElasticsearchLogstashHandler$#"),
        // ext-redis, every class of a Symfony component whose name starts with Redis (the cache
        // adapters, their proxies, the session handler), the log handlers that write to Redis, and
        // the base class of the cache adapters, whose createConnection() hands out a Redis client.
        $layer('Redis', "#^(Redis|RedisArray|RedisCluster|RedisSentinel|RedisException|RedisClusterException)$|^Symfony{$sep}Component{$sep}(.+{$sep})?Redis[^{$sep}]*$|^Monolog{$sep}Handler{$sep}(RedisHandler|RedisPubSubHandler)$|^Symfony{$sep}Component{$sep}Cache{$sep}Adapter{$sep}AbstractAdapter$#"),
        // ext-amqp, and the log handler that publishes through it.
        $layer('RabbitMq', "#^AMQP[^{$sep}]*$|^Monolog{$sep}Handler{$sep}AmqpHandler$#"),
        // The buses and their transports, the bridges included.
        $layer('Messenger', $in('Symfony', 'Component', 'Messenger')),
        $layer('OpenTelemetry', $in('OpenTelemetry')),
        // The one vendor namespace Contracts and Application may use: constraints
        // declared as attributes on commands and queries (ADR 0009).
        $layer('ValidatorConstraints', $in('Symfony', 'Component', 'Validator', 'Constraints')),
        // Every other class-like outside App\ that is not a PHP internal class and that no layer
        // above claims. PHP internals belong to no layer, so they stay allowed everywhere.
        [
            'name' => 'Vendor',
            'collectors' => [[
                'type' => 'bool',
                'must' => [$classes("#^(?!App{$sep})#")],
                'must_not' => [
                    ['type' => 'php_internal', 'value' => '.*'],
                    $classes("#^(Doctrine|Symfony{$sep}Bridge{$sep}Doctrine|Elastic|OpenTelemetry|Symfony{$sep}Component{$sep}(Messenger|Validator{$sep}Constraints)){$sep}#"),
                    $classes("#^Symfony{$sep}Component{$sep}(.+{$sep})?Redis[^{$sep}]*$#"),
                    $classes("#^Symfony{$sep}Component{$sep}Cache{$sep}Adapter{$sep}(PdoAdapter|DoctrineDbalAdapter|AbstractAdapter)$|^Symfony{$sep}Component{$sep}HttpFoundation{$sep}Session{$sep}Storage{$sep}Handler{$sep}PdoSessionHandler$#"),
                    $classes("#^Monolog{$sep}Handler{$sep}(ElasticsearchHandler|ElasticaHandler|RedisHandler|RedisPubSubHandler|AmqpHandler)$|^Symfony{$sep}Bridge{$sep}Monolog{$sep}Handler{$sep}ElasticsearchLogstashHandler$#"),
                ],
            ]],
        ],
    ];

    $rules = [
        'SharedDomain' => [],
        'SharedApplication' => ['SharedDomain'],
        'SharedInfrastructure' => [...$sharedKernel, 'SharedTelemetry', ...$vendor, ...$clients],
        'SharedTelemetry' => [...$sharedKernel, 'SharedInfrastructure', ...$vendor, ...$clients, 'OpenTelemetry'],
        'SharedUserInterface' => [...$sharedKernel, 'SharedInfrastructure', 'SharedHttpResponse', ...$vendor],
        'SharedHttpResponse' => [...$vendor],
        // Of a module, the delivery layer sees only the use cases it exposes.
        'Delivery' => [...$each($modules, 'ContractsUseCase'), ...$sharedKernel, 'SharedHttpResponse', ...$vendor],
    ];

    foreach ($modules as $module) {
        $others = array_values(array_diff($modules, [$module]));
        $ownContracts = [$module.'ContractsUseCase', $module.'ContractsFacade', $module.'ContractsEvent'];
        $application = [$module.'Domain', ...$ownContracts, ...$sharedKernel, 'ValidatorConstraints'];

        array_push(
            $layers,
            // Commands and queries exposed to the delivery layer, with their results.
            $layer($module.'ContractsUseCase', $in('App', $module, 'Contracts', '(Command|Query)')),
            // Integration events, consumed by other modules' event handlers.
            $layer($module.'ContractsEvent', $in('App', $module, 'Contracts', 'Event')),
            // The rest of Contracts: the facade interface and its DTOs, consumed by
            // other modules' ACL adapters.
            $layer($module.'ContractsFacade', "#^App{$sep}{$module}{$sep}Contracts{$sep}(?!(Command|Query|Event){$sep})#"),
            $layer($module.'Domain', $in('App', $module, 'Domain')),
            $layer($module.'ApplicationEventHandler', $in('App', $module, 'Application', 'EventHandler')),
            $layer($module.'Application', "#^App{$sep}{$module}{$sep}Application{$sep}(?!EventHandler{$sep})#"),
            $layer($module.'InfrastructureAcl', $in('App', $module, 'Infrastructure', 'Acl')),
            $layer($module.'Infrastructure', "#^App{$sep}{$module}{$sep}Infrastructure{$sep}(?!Acl{$sep})#"),
            $layer($module.'UserInterface', $in('App', $module, 'UserInterface')),
        );

        $rules[$module.'ContractsUseCase'] = ['ValidatorConstraints'];
        $rules[$module.'ContractsEvent'] = [];
        $rules[$module.'ContractsFacade'] = [];
        $rules[$module.'Domain'] = ['SharedDomain', 'OrmMapping'];
        $rules[$module.'Application'] = $application;
        $rules[$module.'ApplicationEventHandler'] = [
            ...$application,
            $module.'Application',
            // Another module is heard only through its integration events, in an event handler...
            ...$each($others, 'ContractsEvent'),
        ];
        $rules[$module.'Infrastructure'] = [
            $module.'Domain',
            $module.'Application',
            ...$ownContracts,
            ...$sharedKernel,
            'SharedInfrastructure',
            ...$vendor,
            ...$clients,
        ];
        $rules[$module.'InfrastructureAcl'] = [
            $module.'Domain',
            $module.'Application',
            ...$sharedKernel,
            'SharedInfrastructure',
            ...$vendor,
            // ...and called only through its facade, from an adapter in Infrastructure\Acl.
            ...$each($others, 'ContractsFacade'),
        ];
        $rules[$module.'UserInterface'] = [
            $module.'Application',
            $module.'ContractsUseCase',
            ...$sharedKernel,
            'SharedInfrastructure',
            ...$vendor,
        ];
    }

    // Anything under App\ that no layer above claims: a class outside the layer
    // directories of a module, of Shared or of Delivery. It may depend on nothing
    // and nothing may depend on it, so misplaced code fails the build.
    $claimed = [
        $classes("#^App{$sep}Kernel$#"),
        $classes($in('App', 'Delivery')),
        $classes($in('App', 'Shared', '(Domain|Application|Infrastructure|UserInterface)')),
    ];
    if ([] !== $modules) {
        $claimed[] = $classes($in('App', '('.implode('|', $modules).')', '(Contracts|Domain|Application|Infrastructure|UserInterface)'));
    }
    $layers[] = [
        'name' => 'Unassigned',
        'collectors' => [['type' => 'bool', 'must' => [$classes($in('App'))], 'must_not' => $claimed]],
    ];
    $rules['Unassigned'] = [];

    $container->extension('deptrac', [
        'paths' => ['./src'],
        'cache_file' => './var/.deptrac.cache',
        'layers' => $layers,
        'ruleset' => $rules,
    ]);
};
