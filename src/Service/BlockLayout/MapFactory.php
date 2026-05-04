<?php
namespace Mapping\Service\BlockLayout;

use Interop\Container\ContainerInterface;
use Mapping\Site\BlockLayout\Map;
use Mapping\Site\BlockLayout\MapGroups;
use Mapping\Site\BlockLayout\MapQuery;
use Laminas\ServiceManager\Factory\FactoryInterface;

class MapFactory implements FactoryInterface
{
    public function __invoke(ContainerInterface $services, $requestedName, ?array $options = null)
    {
        switch ($requestedName) {
            case 'mappingMapGroups':
                $blockLayout = new MapGroups;
                $blockLayout->setFormElementManager($services->get('FormElementManager'));
                $blockLayout->setConnection($services->get('Omeka\Connection'));
                $blockLayout->setAcl($services->get('Omeka\Acl'));
                $blockLayout->setAuthenticationService($services->get('Omeka\AuthenticationService'));
                break;
            case 'mappingMapQuery':
                $blockLayout = new MapQuery;
                $blockLayout->setModuleManager($services->get('Omeka\ModuleManager'));
                $blockLayout->setFormElementManager($services->get('FormElementManager'));
                $blockLayout->setConnection($services->get('Omeka\Connection'));
                $blockLayout->setApiManager($services->get('Omeka\ApiManager'));
                break;
            case 'mappingMap':
                $blockLayout = new Map;
                $blockLayout->setModuleManager($services->get('Omeka\ModuleManager'));
                $blockLayout->setFormElementManager($services->get('FormElementManager'));
                $blockLayout->setConnection($services->get('Omeka\Connection'));
                $blockLayout->setApiManager($services->get('Omeka\ApiManager'));
                break;
        }
        return $blockLayout;
    }
}
