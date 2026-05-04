<?php
namespace Mapping\Form\Fieldset;

use Laminas\Form\Fieldset;
use Omeka\Stdlib\HtmlPurifier;

class TimelineFieldset extends Fieldset
{
    /**
     * Data types that can populate the timeline, keyed by the prefix of the
     * stored "data_type_properties" ("namespace:type").
     */
    const TIMELINE_DATA_TYPES = [
        'numeric:timestamp' => 'numeric:timestamp',
        'numeric:interval' => 'numeric:interval',
        'edtf:date' => 'edtf',
    ];

    protected $htmlPurifier;

    /**
     * @var array Value options of the timeline property, grouped by data type.
     */
    protected $timelinePropertyOptions = [];

    public function init()
    {
        $this->add([
            'type' => 'text',
            'name' => 'o:block[__blockIndex__][o:data][timeline][title_headline]',
            'options' => [
                'label' => 'Title headline', // @translate
            ],
        ]);
        $this->add([
            'type' => 'textarea',
            'name' => 'o:block[__blockIndex__][o:data][timeline][title_text]',
            'options' => [
                'label' => 'Title text', // @translate
            ],
            'attributes' => [
                'class' => 'block-html full wysiwyg',
            ],
        ]);
        $this->add([
            'type' => 'select',
            'name' => 'o:block[__blockIndex__][o:data][timeline][fly_to]',
            'options' => [
                'label' => 'Fly to', // @translate
                'info' => 'Select the map view to fly to when navigating between events.', // @translate
                'empty_option' => 'Default view', // @translate
                'value_options' => [
                    '0' => 'Event marker, zoom 0', // @translate
                    '2' => 'Event marker, zoom 2', // @translate
                    '4' => 'Event marker, zoom 4', // @translate
                    '6' => 'Event marker, zoom 6', // @translate
                    '8' => 'Event marker, zoom 8', // @translate
                    '10' => 'Event marker, zoom 10', // @translate
                    '12' => 'Event marker, zoom 12', // @translate
                    '14' => 'Event marker, zoom 14', // @translate
                    '16' => 'Event marker, zoom 16', // @translate
                    '18' => 'Event marker, zoom 18', // @translate
                ],
            ],
        ]);
        $this->add([
            'type' => 'checkbox',
            'name' => 'o:block[__blockIndex__][o:data][timeline][show_contemporaneous]',
            'options' => [
                'label' => 'Show contemporaneous events?', // @translate
                'info' => 'Check this if you want to show all events on the map that exist in the same time period as the current event (default view only).', // @translate
            ],
        ]);
        $this->add([
            'type' => 'select',
            'name' => 'o:block[__blockIndex__][o:data][timeline][timeline_theme]',
            'options' => [
                'label' => 'Timeline theme', // @translate
                'info' => 'Select the TimelineJS theme.', // @translate
                'empty_option' => 'Default', // @translate
                'value_options' => [
                    'contrast' => 'Contrast', // @translate
                    'dark' => 'Dark', // @translate
                ],
            ],
        ]);
        $this->add([
            'type' => 'select',
            'name' => 'o:block[__blockIndex__][o:data][timeline][timenav_position]',
            'options' => [
                'label' => 'Timeline navigation position', // @translate
                'info' => 'Select the position of the timeline navigation.', // @translate
                'value_options' => [
                    'full_width_below' => 'Full width, below story slider and map', // @translate
                    'full_width_above' => 'Full width, above story slider and map', // @translate
                ],
            ],
        ]);
        if ($this->timelinePropertyOptions) {
            $this->add([
                'type' => 'select',
                'name' => 'o:block[__blockIndex__][o:data][timeline][data_type_properties]',
                'options' => [
                    'label' => 'Property', // @translate
                    'info' => 'Select the timestamp, interval or EDTF property to use when populating the timeline.', // @translate
                    'empty_option' => '',
                    'value_options' => $this->timelinePropertyOptions,
                ],
                'attributes' => [
                    'class' => 'chosen-select',
                    'data-placeholder' => 'Select property…', // @translate
                ],
            ]);
        }
    }

    public function filterBlockData(array $rawData)
    {
        $data = [
            'timeline' => [
                'title_headline' => null,
                'title_text' => null,
                'fly_to' => null,
                'show_contemporaneous' => null,
                'timeline_theme' => empty($rawData) ? 'contrast' : null,
                'timenav_position' => null,
                'data_type_properties' => null,
            ],
        ];

        if (isset($rawData['timeline']['title_headline'])) {
            $data['timeline']['title_headline'] = $this->htmlPurifier->purify($rawData['timeline']['title_headline']);
        }
        if (isset($rawData['timeline']['title_text'])) {
            $data['timeline']['title_text'] = $this->htmlPurifier->purify($rawData['timeline']['title_text']);
        }
        if (isset($rawData['timeline']['fly_to']) && is_numeric($rawData['timeline']['fly_to'])) {
            $data['timeline']['fly_to'] = $rawData['timeline']['fly_to'];
        }
        if (isset($rawData['timeline']['show_contemporaneous']) && $rawData['timeline']['show_contemporaneous']) {
            $data['timeline']['show_contemporaneous'] = true;
        }
        if (isset($rawData['timeline']['timeline_theme']) && in_array($rawData['timeline']['timeline_theme'], ['contrast', 'dark'])) {
            $data['timeline']['timeline_theme'] = $rawData['timeline']['timeline_theme'];
        }
        if (isset($rawData['timeline']['timenav_position']) && in_array($rawData['timeline']['timenav_position'], ['full_width_below', 'full_width_above'])) {
            $data['timeline']['timenav_position'] = $rawData['timeline']['timenav_position'];
        }
        if (isset($rawData['timeline']['data_type_properties'])) {
            // Anticipate future use of multiple numeric properties per
            // timeline by saving an array of properties.
            if (is_string($rawData['timeline']['data_type_properties'])) {
                $rawData['timeline']['data_type_properties'] = [$rawData['timeline']['data_type_properties']];
            }
            if (is_array($rawData['timeline']['data_type_properties'])) {
                foreach ($rawData['timeline']['data_type_properties'] as $dataTypeProperty) {
                    if (is_string($dataTypeProperty)) {
                        $dataTypeProperty = explode(':', $dataTypeProperty);
                        if (3 === count($dataTypeProperty)) {
                            [$namespace, $type, $propertyId] = $dataTypeProperty;
                            if (isset(self::TIMELINE_DATA_TYPES[$namespace . ':' . $type])
                                && is_numeric($propertyId)
                            ) {
                                $data['timeline']['data_type_properties'][] = sprintf('%s:%s:%s', $namespace, $type, $propertyId);
                            }
                        }
                    }
                }
            }
        }

        return $data;
    }

    public function setTimelinePropertyOptions(array $timelinePropertyOptions): self
    {
        $this->timelinePropertyOptions = $timelinePropertyOptions;
        return $this;
    }

    public function setHtmlPurifier(HtmlPurifier $htmlPurifier)
    {
        $this->htmlPurifier = $htmlPurifier;
    }
}
