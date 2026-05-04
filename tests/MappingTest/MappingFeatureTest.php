<?php declare(strict_types=1);

namespace MappingTest;

use CommonTest\AbstractTestCase;

/**
 * Cover the MappingFeature ↔ Resource link widened to support both Media and
 * DigitalObject targets.
 */
class MappingFeatureTest extends AbstractTestCase
{
    protected array $createdIds = [];

    public function setUp(): void
    {
        parent::setUp();
        $this->loginAdmin();
    }

    public function tearDown(): void
    {
        if ($this->createdIds) {
            $api = $this->api();
            foreach (array_reverse($this->createdIds) as $entry) {
                [$type, $id] = $entry;
                try {
                    $api->delete($type, $id);
                } catch (\Throwable $e) {
                }
            }
            $this->createdIds = [];
        }
        parent::tearDown();
    }

    protected function loginAdmin(): void
    {
        $auth = $this->getService('Omeka\AuthenticationService');
        if ($auth->hasIdentity()) {
            return;
        }
        $adapter = $auth->getAdapter();
        $adapter->setIdentity('admin@example.com');
        $adapter->setCredential('root');
        $auth->authenticate();
    }

    protected function api(): \Omeka\Api\Manager
    {
        return $this->getService('Omeka\ApiManager');
    }

    protected function track(string $type, int $id): void
    {
        $this->createdIds[] = [$type, $id];
    }

    /**
     * Persist a minimal file-backed digital object through the entity manager.
     *
     * The api create operation requires an actual uploaded file or a url, which
     * is not available offline, so the adapter pipeline is bypassed here.
     */
    protected function persistDigitalObject(): \Omeka\Api\Representation\AbstractResourceEntityRepresentation
    {
        $entityManager = $this->getService('Omeka\EntityManager');
        $entity = new \DigitalObject\Entity\DigitalObject();
        $entity->setCreated(new \DateTime('now'));
        $entity->setStorageId(bin2hex(random_bytes(8)));
        $entity->setExtension('jpg');
        $entity->setMediaType('image/jpeg');
        $entity->setSha256(hash('sha256', uniqid('do', true)));
        $entity->setSize(1);
        $entity->setHasOriginal(true);
        $entityManager->persist($entity);
        $entityManager->flush();

        $digitalObject = $this->api()->read('digital_objects', $entity->getId())->getContent();
        $this->track('digital_objects', $digitalObject->id());

        return $digitalObject;
    }

    public function testFeatureAcceptsDigitalObjectViaResourceKey(): void
    {
        if (!class_exists('DigitalObject\Module', false)) {
            $this->markTestSkipped('Requires DigitalObject module.');
        }

        $item = $this->api()->create('items', [])->getContent();
        $this->track('items', $item->id());

        $do = $this->persistDigitalObject();

        $feature = $this->api()->create('mapping_features', [
            'o:item' => ['o:id' => $item->id()],
            'o:resource' => ['o:id' => $do->id()],
            'o-module-mapping:geography-type' => 'Point',
            'o-module-mapping:geography-coordinates' => [2.3522, 48.8566],
        ])->getContent();
        $this->track('mapping_features', $feature->id());

        $read = $this->api()->read('mapping_features', $feature->id())->getContent();
        $linked = $read->linkedResource();

        self::assertNotNull($linked, 'linkedResource must return the DO.');
        self::assertSame('digital_objects', $linked->resourceName());
        self::assertSame($do->id(), $linked->id());
        self::assertNull($read->media(), 'media() BC accessor must return null for a DO link.');

        $jsonLd = json_decode(json_encode($read), true);
        self::assertNull($jsonLd['o:media']);
        self::assertNotNull($jsonLd['o:digital_object']);
        self::assertSame($do->id(), $jsonLd['o:digital_object']['o:id']);
        self::assertSame($do->id(), $jsonLd['o:resource']['o:id']);
    }

    public function testFeatureAcceptsDigitalObjectViaLegacyDigitalObjectKey(): void
    {
        if (!class_exists('DigitalObject\Module', false)) {
            $this->markTestSkipped('Requires DigitalObject module.');
        }

        $item = $this->api()->create('items', [])->getContent();
        $this->track('items', $item->id());

        $do = $this->persistDigitalObject();

        $feature = $this->api()->create('mapping_features', [
            'o:item' => ['o:id' => $item->id()],
            'o:digital_object' => ['o:id' => $do->id()],
            'o-module-mapping:geography-type' => 'Point',
            'o-module-mapping:geography-coordinates' => [0, 0],
        ])->getContent();
        $this->track('mapping_features', $feature->id());

        $read = $this->api()->read('mapping_features', $feature->id())->getContent();
        self::assertSame($do->id(), $read->linkedResource()->id());
    }

    public function testQueryByResourceIdMatchesFeaturesLinkedToDigitalObject(): void
    {
        if (!class_exists('DigitalObject\Module', false)) {
            $this->markTestSkipped('Requires DigitalObject module.');
        }

        $item = $this->api()->create('items', [])->getContent();
        $this->track('items', $item->id());

        $do = $this->persistDigitalObject();

        $feature = $this->api()->create('mapping_features', [
            'o:item' => ['o:id' => $item->id()],
            'o:resource' => ['o:id' => $do->id()],
            'o-module-mapping:geography-type' => 'Point',
            'o-module-mapping:geography-coordinates' => [1, 2],
        ])->getContent();
        $this->track('mapping_features', $feature->id());

        $foundByResource = $this->api()->search(
            'mapping_features',
            ['resource_id' => $do->id()]
        )->getContent();
        $foundByDo = $this->api()->search(
            'mapping_features',
            ['digital_object_id' => $do->id()]
        )->getContent();
        $foundByMedia = $this->api()->search(
            'mapping_features',
            ['media_id' => $do->id()]
        )->getContent();

        $ids = static fn (array $list) => array_map(fn ($r) => $r->id(), $list);

        self::assertContains($feature->id(), $ids($foundByResource));
        self::assertContains($feature->id(), $ids($foundByDo));
        // media_id widened to resource: the DO id matches too.
        self::assertContains($feature->id(), $ids($foundByMedia));
    }
}
