<?php
namespace InSpace\NovaCraft;

use craft\elements\Entry;
use craft\elements\User;
use craft\models\Section;
use RuntimeException;

/** Sibling placement belongs to the local, synchronized design, never to delivery input. */
final class StructurePlacement
{
    public static function capture(Entry $entry): array
    {
        $section = $entry->getSection();
        $format = $section->getSiteSettings()[$entry->siteId]->uriFormat ?? '';
        if ($section->type !== Section::TYPE_STRUCTURE || !$section->structureId || !$entry->level
            || ($section->maxLevels && $entry->level > $section->maxLevels)
            || !$format || !$entry->slug || !str_ends_with('/'.$entry->uri,'/'.$entry->slug)) {
            throw new RuntimeException('Choose a Structure example with a URL ending in its own slug.');
        }
        // A fixed landing page can happen to have the same slug as its static URL.
        $probe = clone $entry;
        $probe->slug = 'nova-route-probe';
        $prefix = substr($entry->uri,0,-strlen($entry->slug));
        if (\Craft::$app->getView()->renderObjectTemplate($format,$probe) !== $prefix.$probe->slug) {
            throw new RuntimeException('Choose a Structure page whose siblings can have distinct slugs.');
        }
        $parents = [];
        for ($row=$entry; $row->level > 1; $row=$parent) {
            $parent = $row->getParent();
            if (!$parent || $parent->level !== $row->level-1 || $parent->sectionId != $entry->sectionId
                || $parent->siteId != $entry->siteId || !$parent->getIsCanonical() || $parent->getStatus() !== 'live') {
                throw new RuntimeException('Choose an example under a live parent on this site.');
            }
            $parents[] = [$parent->id,$parent->uid,$parent->slug];
        }
        return ['section'=>$section->uid,'site'=>$entry->siteId,'format'=>$format,'prefix'=>$prefix,'parents'=>$parents];
    }

    public static function validate(Entry $entry, array $placement, User $actor): void
    {
        if (self::capture($entry) !== $placement) {
            throw new RuntimeException('The Structure branch or URL changed. Review the layout and synchronize again.');
        }
        for ($parent=$entry->getParent(); $parent; $parent=$parent->getParent()) {
            if (!$parent->canView($actor)) { throw new RuntimeException('The posting user cannot access the Structure branch.'); }
        }
    }
}
