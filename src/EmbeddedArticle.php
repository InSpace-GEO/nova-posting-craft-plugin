<?php
namespace InSpace\NovaCraft;

use craft\elements\Entry;
use RuntimeException;

/** Preserve owned, standalone CKEditor entries at boundaries between complete HTML blocks. */
final class EmbeddedArticle
{
    private const MARKER = '~<craft-entry data-entry-id="([1-9][0-9]*)"(?: data-site-id="([1-9][0-9]*)")?>(?:&nbsp;|\x{a0}|\s)*</craft-entry>~u';

    private static function blocks(string $html): ?array
    {
        $parts = [];
        $stack = [];
        $offset = 0;
        $tokens = preg_split('~(<(?:[^<>"\']|"[^"]*"|\'[^\']*\')+>)~',$html,-1,PREG_SPLIT_DELIM_CAPTURE);
        if (!$tokens) { return null; }
        foreach ($tokens as $i=>$token) {
            if ($i%2 === 0) {
                if (!$stack && trim($token) !== '') { return null; }
                $offset += strlen($token);
                continue;
            }
            if (!preg_match('~^<(/?)([a-z][a-z0-9-]*)(?:\s|/?>)~i',$token,$m)) { return null; }
            $tag = strtolower($m[2]);
            if (!$stack) {
                if (!in_array($tag,['p','h1','h2','h3','h4','h5','h6','ul','ol','blockquote','craft-entry'],true)) { return null; }
                $start = $offset;
            } elseif ($tag === 'craft-entry' && !$m[1] && $stack !== ['p']) { return null; }
            if ($m[1]) {
                if (array_pop($stack) !== $tag) { return null; }
            } elseif (!in_array($tag,['br','img'],true)) { $stack[] = $tag; }
            $offset += strlen($token);
            if (!$stack) { $parts[] = [$start,$offset,substr($html,$start,$offset-$start)]; }
        }
        return $stack ? null : $parts;
    }

    public static function previewBlocks(string $html): array
    {
        $parts = [];
        foreach (self::blocks($html) ?? [] as [,,$block]) {
            if (!preg_match('~^<(p|h[1-6]|ul|ol|blockquote)\b~i',$block,$match)) { continue; }
            $text = trim(html_entity_decode(strip_tags($block),ENT_QUOTES|ENT_HTML5,'UTF-8'));
            if ($text !== '') { $parts[] = ['tag'=>strtolower($match[1]),'text'=>$text]; }
        }
        return $parts;
    }

    public static function anchors(string $html): ?array
    {
        if (strlen($html) > 1048576) { return null; }
        $blocks = self::blocks($html);
        if (!$blocks) { return null; }
        $anchors = $markup = $sites = [];
        $count = 0;
        foreach ($blocks as [,,$block]) {
            if (stripos($block,'<craft-entry') === false) { $count++; continue; }
            $tag = str_starts_with($block,'<p>') && str_ends_with($block,'</p>') ? trim(substr($block,3,-4)) : $block;
            if (!preg_match(self::MARKER,$tag,$match) || $match[0] !== $tag || isset($anchors[$match[1]])) { return null; }
            $markup[] = $block;
            if (isset($match[2])) { $sites[] = (int)$match[2]; }
            $anchors[$match[1]] = $count;
        }
        return $anchors && count($anchors) <= 100 && $count ? ['positions'=>$anchors,'count'=>$count,'markup'=>$markup,'sites'=>$sites] : null;
    }

    public static function withCopiedIds(string $html,array $anchors): string
    {
        $ids = array_keys($anchors['positions']);
        $next = 0;
        return preg_replace_callback(self::MARKER,static function ($match) use ($ids,&$next) {
            $id = $ids[$next++] ?? throw new RuntimeException('Craft dropped an embedded entry.');
            return str_replace('data-entry-id="'.$match[1].'"','data-entry-id="'.$id.'"',$match[0]);
        },$html);
    }

    public static function merge(string $design,string $current,string $replacement): string
    {
        $layout = self::anchors($design);
        $copy = self::anchors($current);
        $blocks = self::blocks($replacement);
        if (!$layout || !$blocks || !$copy || count($copy['markup']) !== count($layout['positions']) || stripos($replacement,'<craft-entry') !== false) {
            throw new RuntimeException('The article requires complete text blocks and the original embedded entries.');
        }
        $result = $replacement;
        foreach (array_reverse(array_values($layout['positions']),true) as $index=>$before) {
            $boundary = $before === $layout['count'] ? count($blocks) : $before;
            if ($before && $before < $layout['count'] && $boundary >= count($blocks)) {
                throw new RuntimeException('Supply enough article blocks to retain text on both sides of the embedded entry.');
            }
            $offset = $boundary ? $blocks[$boundary-1][1] : 0;
            $result = substr_replace($result,$copy['markup'][$index],$offset,0);
        }
        return $result;
    }

    public static function owned(Entry $owner,string $handle,string $html): bool
    {
        $layout = self::anchors($html);
        if (!$layout || array_diff($layout['sites'],[$owner->siteId]) || !$owner->id || !method_exists(Entry::find(),'owner')) { return false; }
        $field = $owner->getFieldLayout()->getFieldByHandle($handle);
        $children = Entry::find()->owner($owner)->fieldId($field->id)->siteId($owner->siteId)->status(null)->all();
        $ids = $layout['positions'];
        foreach ($children as $child) {
            if ($child->primaryOwnerId != $owner->id || !isset($ids[$child->id])) { return false; }
            unset($ids[$child->id]);
        }
        return !$ids;
    }
}
