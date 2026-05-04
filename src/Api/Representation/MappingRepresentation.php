<?php
namespace Mapping\Api\Representation;

use Omeka\Api\Representation\AbstractEntityRepresentation;

class MappingRepresentation extends AbstractEntityRepresentation
{
    public function getJsonLdType()
    {
        return 'o-module-mapping:Map';
    }

    public function getJsonLd()
    {
        return [
            'o:item' => $this->item()->getReference(),
            'o-module-mapping:bounds' => $this->bounds(),
        ];
    }

    public function item()
    {
        return $this->getAdapter('items')
            ->getRepresentation($this->resource->getItem());
    }

    public function bounds()
    {
        return $this->resource->getBounds();
    }

    public function primaryMedia()
    {
        $item = $this->item();
        if (!$item) {
            return null;
        }
        $primary = $item->primaryMedia();
        if ($primary) {
            return $primary;
        }
        $eventManager = $this->getEventManager();
        $args = $eventManager->prepareArgs(['resource' => $item, 'primary' => null]);
        $eventManager->trigger('rep.resource.primary_media', $this, $args);
        return $args['primary'];
    }
}
