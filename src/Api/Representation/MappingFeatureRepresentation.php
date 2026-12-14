<?php
namespace Mapping\Api\Representation;

use Omeka\Api\Representation\AbstractEntityRepresentation;

class MappingFeatureRepresentation extends AbstractEntityRepresentation
{
    public function getJsonLdType()
    {
        return 'o-module-mapping:Feature';
    }

    public function getJsonLd()
    {
        $linked = $this->linkedResource();
        $resourceJsonLd = $linked ? $linked->getReference() : null;
        $resourceName = $linked ? $linked->resourceName() : null;
        return [
            'o:item' => $this->item()->getReference(),
            'o:media' => $resourceName === 'media' ? $resourceJsonLd : null,
            'o:digital_object' => $resourceName === 'digital_objects' ? $resourceJsonLd : null,
            'o:resource' => $resourceJsonLd,
            'o:label' => $this->label(),
            'o-module-mapping:geography-type' => $this->geographyType(),
            'o-module-mapping:geography-coordinates' => $this->geographyCoordinates(),
        ];
    }

    public function item()
    {
        return $this->getAdapter('items')
            ->getRepresentation($this->resource->getItem());
    }

    /**
     * Return the linked resource representation, with visibility check.
     */
    public function linkedResource()
    {
        $linked = $this->resource->getResource();
        if (!$linked) {
            return null;
        }
        $em = $this->getServiceLocator()->get('Omeka\EntityManager');
        $entity = $em->getRepository(\Omeka\Entity\Resource::class)
            ->findOneBy(['id' => $linked->getId()]);
        if (!$entity) {
            return null;
        }
        $resourceName = $em->getClassMetadata(get_class($entity))->discriminatorValue ?? null;
        $adapterName = match (get_class($entity)) {
            \Omeka\Entity\Media::class => 'media',
            \DigitalObject\Entity\DigitalObject::class => 'digital_objects',
            default => 'resources',
        };
        return $this->getAdapter($adapterName)->getRepresentation($entity);
    }

    /**
     * Return the linked resource only when it is a Media.
     *
     * @deprecated Use linkedResource().
     */
    public function media()
    {
        $linked = $this->linkedResource();
        return $linked instanceof \Omeka\Api\Representation\MediaRepresentation
            ? $linked
            : null;
    }

    public function label()
    {
        return $this->resource->getLabel();
    }

    public function geography()
    {
        return $this->resource->getGeography();
    }

    public function geographyType()
    {
        return $this->geography()->getType();
    }

    public function geographyCoordinates()
    {
        return $this->geography()->toArray();
    }
}
