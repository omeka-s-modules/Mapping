<?php
namespace Mapping\Site\BlockLayout;

use Composer\Semver\Comparator;
use Doctrine\DBAL\Connection;
use Laminas\View\Renderer\PhpRenderer;
use Mapping\Module;
use NumericDataTypes\DataType\Timestamp;
use Omeka\Api\Exception\NotFoundException;
use Omeka\Module\Manager as ModuleManager;
use Omeka\Site\BlockLayout\AbstractBlockLayout;

abstract class AbstractMap extends AbstractBlockLayout
{
    protected $moduleManager;

    protected $formElementManager;

    protected $connection;

    protected $apiManager;

    /**
     * @var \Omeka\Api\Representation\PropertyRepresentation[]
     */
    protected $timelineProperties = [];

    public function prepareForm(PhpRenderer $view)
    {
        $view->headLink()->appendStylesheet($view->assetUrl('vendor/leaflet/dist/leaflet.css', 'Mapping'));
        $view->headLink()->appendStylesheet($view->assetUrl('vendor/leaflet.fullscreen/Control.FullScreen.css', 'Mapping'));

        $view->headLink()->appendStylesheet($view->assetUrl('css/mapping-admin.css', 'Mapping'));
        $view->headLink()->appendStylesheet($view->assetUrl('css/mapping-block-form.css', 'Mapping'));

        $view->headScript()->appendFile($view->assetUrl('vendor/leaflet/dist/leaflet.js', 'Mapping'));
        $view->mappingBasemapAssets();
        $view->headScript()->appendFile($view->assetUrl('vendor/leaflet.fullscreen/Control.FullScreen.js', 'Mapping'));

        $view->headScript()->appendFile($view->assetUrl('js/mapping-block-form.js', 'Mapping'));
        $view->headScript()->appendFile($view->assetUrl('js/control.default-view.js', 'Mapping'));
    }

    public function prepareRender(PhpRenderer $view)
    {
        $view->headLink()->appendStylesheet($view->assetUrl('vendor/leaflet/dist/leaflet.css', 'Mapping'));
        $view->headLink()->appendStylesheet($view->assetUrl('vendor/leaflet.markercluster/dist/MarkerCluster.css', 'Mapping'));
        $view->headLink()->appendStylesheet($view->assetUrl('vendor/leaflet.markercluster/dist/MarkerCluster.Default.css', 'Mapping'));
        $view->headLink()->appendStylesheet($view->assetUrl('vendor/leaflet-groupedlayercontrol/dist/leaflet.groupedlayercontrol.min.css', 'Mapping'));
        $view->headLink()->appendStylesheet($view->assetUrl('vendor/leaflet.fullscreen/Control.FullScreen.css', 'Mapping'));

        $view->headLink()->appendStylesheet($view->assetUrl('css/mapping.css', 'Mapping'));

        $view->headScript()->appendFile($view->assetUrl('vendor/leaflet/dist/leaflet.js', 'Mapping'));
        $view->headScript()->appendFile($view->assetUrl('vendor/leaflet.markercluster/dist/leaflet.markercluster-src.js', 'Mapping'));
        $view->mappingBasemapAssets();
        $view->headScript()->appendFile($view->assetUrl('vendor/leaflet-groupedlayercontrol/dist/leaflet.groupedlayercontrol.min.js', 'Mapping'));
        $view->headScript()->appendFile($view->assetUrl('vendor/leaflet.fullscreen/Control.FullScreen.js', 'Mapping'));
        $view->headScript()->appendFile($view->assetUrl('vendor/Leaflet.Deflate/dist/L.Deflate.js', 'Mapping'));
        $view->headScript()->appendFile($view->assetUrl('vendor/@allmaps/leaflet/dist/bundled/allmaps-leaflet-1.9.umd.js', 'Mapping'));
        $view->headScript()->appendFile($view->assetUrl('vendor/@alcalin/leaflet-tilelayer-wmts/dist/leaflet.tilelayer.wmts.min.js', 'Mapping'));

        $view->headScript()->appendFile($view->assetUrl('js/MappingModule.js', 'Mapping'));
        $view->headScript()->appendFile($view->assetUrl('js/control.opacity.js', 'Mapping'));
        $view->headScript()->appendFile($view->assetUrl('js/control.fit-bounds.js', 'Mapping'));
        $view->headScript()->appendFile($view->assetUrl('js/control.group-select.js', 'Mapping'));
        $view->headScript()->appendFile($view->assetUrl('js/control.group-item-features.js', 'Mapping'));
        $view->headScript()->appendFile($view->assetUrl('js/mapping-block.js', 'Mapping'));
    }

    /**
     * Is the timeline feature available?
     *
     * @return bool
     */
    public function timelineIsAvailable()
    {
        // Available when the NumericDataTypes module is active and the version
        // >= 1.1.0 (when it introduced interval data type).
        $module = $this->moduleManager->getModule('NumericDataTypes');
        return (
            $module
            && ModuleManager::STATE_ACTIVE === $module->getState()
            && Comparator::greaterThanOrEqualTo($module->getDb('version'), '1.1.0')
        );
    }

    /**
     * Get timeline options.
     *
     * @see https://timeline.knightlab.com/docs/options.html
     * @param srray $data
     * @return array
     */
    public function getTimelineOptions(array $data)
    {
        $options = [
            'debug' => false,
            'timenav_position' => 'bottom',
            'zoom_sequence' => [0.5, 1, 2, 3, 5, 8, 13, 21, 34, 55, 89, 144, 233, 377],
        ];
        if (isset($data['timeline']['timeline_theme']) && $data['timeline']['timeline_theme']) {
            $options['theme'] = $data['timeline']['timeline_theme'];
        }
        return $options;
    }

    /**
     * Get timeline data.
     *
     * @see https://timeline.knightlab.com/docs/json-format.html
     * @param array $events
     * @param array $data
     * @param PhpRenderer $view
     * @return array
     */
    public function getTimelineData(array $events, array $data, PhpRenderer $view)
    {
        $timelineData = [
            'title' => null,
            'events' => $events,
        ];
        // Set the timeline title.
        if (isset($data['timeline']['title_headline']) || isset($data['timeline']['title_text'])) {
            $timelineData['title'] = [
                'text' => [
                    'headline' => $data['timeline']['title_headline'],
                    'text' => $data['timeline']['title_text'],
                ],
            ];
        }
        return $timelineData;
    }

    /**
     * Get a timeline event.
     *
     * @see https://timeline.knightlab.com/docs/json-format.html#json-slide
     * @param int $itemId
     * @param array $dataTypeProperties
     * @return array
     */
    /**
     * Get the ids of the items that can be set on the timeline, limited to 100.
     *
     * Only the items with a numeric value of a timeline property are kept, so
     * the items without date are not read one by one.
     */
    public function getTimelineItemIds(array $itemsQuery, array $dataTypeProperties): array
    {
        // The items without features are skipped early.
        $tables = [
            'numeric:timestamp' => ['numeric_data_types_timestamp', ''],
            'numeric:interval' => ['numeric_data_types_interval', ''],
        ];
        $ids = [];
        foreach ($dataTypeProperties as $dataTypeProperty) {
            $parts = explode(':', $dataTypeProperty);
            [$table, $condition] = $tables[$parts[0] . ':' . ($parts[1] ?? '')] ?? [null, ''];
            if ($table && !empty($parts[2])) {
                $ids = array_merge($ids, $this->connection->fetchFirstColumn(
                    "SELECT DISTINCT `t`.`resource_id` FROM `$table` `t` JOIN `mapping_feature` `f` ON `f`.`item_id` = `t`.`resource_id` WHERE `t`.`property_id` = ?$condition",
                    [(int) $parts[2]]
                ));
            }
        }
        $ids = array_unique(array_map('intval', $ids));
        if (isset($itemsQuery['id'])) {
            $queryIds = is_array($itemsQuery['id']) ? $itemsQuery['id'] : explode(',', (string) $itemsQuery['id']);
            $ids = array_intersect($ids, array_map('intval', $queryIds));
        }
        if (!$ids) {
            return [];
        }
        // TimelineJS is not usable with too many events, and each event requires
        // to read its item.
        $itemsQuery['id'] = array_values($ids);
        $itemsQuery['has_features'] = true;
        $itemsQuery['limit'] = 100;
        return array_values($this->apiManager->search('items', $itemsQuery, ['returnScalar' => 'id'])->getContent());
    }

    public function getTimelineEvent($itemId, array $dataTypeProperties, $view)
    {
        $query = [
            'id' => $itemId,
            'has_features' => true,
        ];
        $item = $view->api()->searchOne('items', $query)->getContent();
        if (!$item) {
            // This item has no features.
            return;
        }
        $property = null;
        $dataType = null;
        $value = null;
        foreach ($dataTypeProperties as $dataTypeProperty) {
            $dataTypeProperty = explode(':', $dataTypeProperty);
            if (!array_key_exists($dataTypeProperty[2], $this->timelineProperties)) {
                try {
                    $this->timelineProperties[$dataTypeProperty[2]] = $view->api()->read('properties', $dataTypeProperty[2])->getContent();
                } catch (NotFoundException $e) {
                    $this->timelineProperties[$dataTypeProperty[2]] = null;
                }
            }
            $property = $this->timelineProperties[$dataTypeProperty[2]];
            if (!$property) {
                // Invalid property.
                continue;
            }
            $dataType = sprintf('%s:%s', $dataTypeProperty[0], $dataTypeProperty[1]);
            $value = $item->value($property->term(), ['type' => $dataType]);
            if ($value) {
                // Set only the first matching numeric value.
                break;
            }
        }
        if (!$value) {
            // This item has no numeric values.
            return;
        }

        // Set the unique ID and "text" object.
        $title = $item->value('dcterms:title');
        $description = $item->value('dcterms:description');
        $event = [
            'unique_id' => (string) $item->id(), // must cast to string
            'text' => [
                'headline' => $item->link($item->displayTitle(null, $view->lang()), null, ['target' => '_blank']),
                'text' => $item->displayDescription(),
            ],
        ];

        // Set the "media" object.
        $media = $item->primaryMedia();
        if ($media) {
            $event['media'] = [
                'url' => $media->thumbnailUrl('large'),
                'thumbnail' => $media->thumbnailUrl('medium'),
                'link' => $item->url(),
                'alt' => $media->altTextResolved(),
            ];
        }

        // Set the start and end "date" objects.
        if ('numeric:timestamp' === $dataType) {
            $dateTime = Timestamp::getDateTimeFromValue($value->value());
            $event['start_date'] = [
                'year' => $dateTime['year'],
                'month' => $dateTime['month'],
                'day' => $dateTime['day'],
                'hour' => $dateTime['hour'],
                'minute' => $dateTime['minute'],
                'second' => $dateTime['second'],
            ];
        } elseif ('numeric:interval' === $dataType) {
            [$intervalStart, $intervalEnd] = explode('/', $value->value());
            $dateTimeStart = Timestamp::getDateTimeFromValue($intervalStart);
            $event['start_date'] = [
                'year' => $dateTimeStart['year'],
                'month' => $dateTimeStart['month'],
                'day' => $dateTimeStart['day'],
                'hour' => $dateTimeStart['hour'],
                'minute' => $dateTimeStart['minute'],
                'second' => $dateTimeStart['second'],
            ];
            $dateTimeEnd = Timestamp::getDateTimeFromValue($intervalEnd, false);
            $event['end_date'] = [
                'year' => $dateTimeEnd['year'],
                'month' => $dateTimeEnd['month_normalized'],
                'day' => $dateTimeEnd['day_normalized'],
                'hour' => $dateTimeEnd['hour_normalized'],
                'minute' => $dateTimeEnd['minute_normalized'],
                'second' => $dateTimeEnd['second_normalized'],
            ];
            // Format as NumericDataTypes renders intervals, so the timeline
            // agrees with item pages. Formatting the DateTime directly prints
            // the raw signed year, e.g. "-0001" rather than "1 BC".
            $event['display_date'] = sprintf(
                '%s — %s',
                Timestamp::getFormattedDateTimeFromValue($intervalStart, true, ['lang' => $view->lang()]),
                Timestamp::getFormattedDateTimeFromValue($intervalEnd, false, ['lang' => $view->lang()])
            );
        }
        return $event;
    }

    public function setFormElementManager($formElementManager)
    {
        $this->formElementManager = $formElementManager;
    }

    public function setModuleManager(ModuleManager $moduleManager)
    {
        $this->moduleManager = $moduleManager;
    }

    public function setConnection(Connection $connection)
    {
        $this->connection = $connection;
    }

    public function setApiManager($apiManager)
    {
        $this->apiManager = $apiManager;
    }
}
