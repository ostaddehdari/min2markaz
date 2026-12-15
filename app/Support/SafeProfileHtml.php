<?php

namespace App\Support;

/** HTML allowed in public counselor introductions; never expose scripts or arbitrary attributes. */
final class SafeProfileHtml
{
    public static function clean(?string $html): string
    {
        $html=(string)$html;
        if ($html==='' || !class_exists(\DOMDocument::class)) return htmlspecialchars($html,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $document=new \DOMDocument('1.0','UTF-8');
        $previous=libxml_use_internal_errors(true);
        try {
            $document->loadHTML('<?xml encoding="UTF-8"?><div id="ensha-profile-root">'.$html.'</div>',
                LIBXML_NONET|LIBXML_HTML_NOIMPLIED|LIBXML_HTML_NODEFDTD);
            $root=$document->getElementsByTagName('div')->item(0);
            if (!$root) return htmlspecialchars($html,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
            self::sanitize($root);
            $output='';
            foreach ($root->childNodes as $child) $output.=$document->saveHTML($child);
            return $output;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private static function sanitize(\DOMNode $parent): void
    {
        $allowed=['p','br','strong','b','em','i','u','ul','ol','li','h2','h3','h4','blockquote','a'];
        $drop=['script','style','iframe','object','embed','form','input','button','svg','math','video','audio','picture','img'];
        for ($node=$parent->firstChild;$node;) {
            $next=$node->nextSibling;
            if ($node instanceof \DOMComment || $node->nodeType===XML_PI_NODE) {
                $parent->removeChild($node);
            } elseif ($node instanceof \DOMElement) {
                $tag=strtolower($node->tagName);
                if (in_array($tag,$drop,true)) {
                    $parent->removeChild($node);
                } else {
                    self::sanitize($node);
                    $href=$tag==='a'?$node->getAttribute('href'):'';
                    while ($node->attributes->length) $node->removeAttributeNode($node->attributes->item(0));
                    if ($tag==='a' && preg_match('~^https?://[^\s]+$~i',$href)) $node->setAttribute('href',$href);
                    if (!in_array($tag,$allowed,true)) {
                        while ($node->firstChild) $parent->insertBefore($node->firstChild,$node);
                        $parent->removeChild($node);
                    }
                }
            } elseif (!($node instanceof \DOMText)) {
                $parent->removeChild($node);
            }
            $node=$next;
        }
    }
}
