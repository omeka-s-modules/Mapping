<?php
namespace Mapping\Entity;

use LongitudeOne\Spatial\PHP\Types\Geography\GeographyInterface;
use Omeka\Entity\AbstractEntity;
use Omeka\Entity\Item;
use Omeka\Entity\Media;
use Omeka\Entity\Resource;

/**
 * @Entity
 */
class MappingFeature extends AbstractEntity
{
    /**
     * @Id
     * @Column(
     *     type="integer",
     *     options={
     *         "unsigned"=true
     *     }
     * )
     * @GeneratedValue(strategy="AUTO")
     */
    protected $id;

    /**
     * @ManyToOne(
     *     targetEntity="Omeka\Entity\Item",
     * )
     * @JoinColumn(
     *     nullable=false,
     *     onDelete="CASCADE"
     * )
     */
    protected $item;

    /**
     * The linked resource may be a Media or a DigitalObject, so linked with
     * table resource, and any other type is managed.
     * Keep name media_id for compability.
     *
     * @ManyToOne(
     *     targetEntity="Omeka\Entity\Resource",
     * )
     * @JoinColumn(
     *     name="resource_id",
     *     referencedColumnName="id",
     *     nullable=true,
     *     onDelete="SET NULL"
     * )
     */
    protected $resource;

    /**
     * @Column(
     *     nullable=true
     * )
     */
    protected $label;

    /**
     * @Column(
     *     type="geography"
     * )
     */
    protected $geography;

    public function getId()
    {
        return $this->id;
    }

    public function setItem(Item $item)
    {
        $this->item = $item;
    }

    public function getItem()
    {
        return $this->item;
    }

    public function setResource(?Resource $resource): void
    {
        $this->resource = $resource;
    }

    public function getResource(): ?Resource
    {
        return $this->resource;
    }

    /**
     * @deprecated Use setResource(). Kept for backward compatibility.
     */
    public function setMedia(?Media $media)
    {
        $this->resource = $media;
    }

    /**
     * @deprecated Use getResource().
     *
     * Return the linked resource only when it is a media.
     */
    public function getMedia()
    {
        return $this->resource instanceof Media
            ? $this->resource
            : null;
    }

    public function setLabel(?string $label)
    {
        $this->label = is_string($label) && '' === trim($label) ? null : $label;
    }

    public function getLabel()
    {
        return $this->label;
    }

    /**
     * Get geography.
     *
     * @return GeographyInterface
     */
    public function getGeography()
    {
        return $this->geography;
    }

    /**
     * Set geography.
     *
     * @param GeographyInterface $geography Geography to set
     */
    public function setGeography(GeographyInterface $geography)
    {
        $this->geography = $geography;
    }
}
