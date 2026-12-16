<?php
use InSpace\NovaCraft\EmbeddedArticle;
require __DIR__.'/../src/EmbeddedArticle.php';

$a = '<craft-entry data-entry-id="11">&nbsp;</craft-entry>';
$b = '<craft-entry data-entry-id="12">&nbsp;</craft-entry>';
$c = '<craft-entry data-entry-id="13">&nbsp;</craft-entry>';
$design = $a.'<h2>Example</h2>'.$b.'<p>Text</p>'.$c;
$copy = str_replace(['11','12','13'],['21','22','23'],$design);
$list = '<ul><li>One</li><li>Two</li></ul>';
$text = '<p>New</p><p>More</p>';
$output = EmbeddedArticle::merge($design,$copy,$list.$text);
if ($output !== str_replace(['11','12','13'],['21','22','23'],$a.$list.$b.$text.$c)) {
    throw new RuntimeException('Unexpected start, middle or end position.');
}
$wrapped = '<p><craft-entry data-entry-id="35" data-site-id="2">&nbsp;</craft-entry></p>';
if (EmbeddedArticle::merge($a.$text,$wrapped.$text,$list) !== $wrapped.$list) {
    throw new RuntimeException('Lost the paragraph wrapper or native site.');
}
foreach (['<p>One'.$a.'</p>',$a.$a.$text,$a,'<p>Unclosed'.$a,$text.'<craft-entry>Unowned</craft-entry>'] as $invalid) {
    if (EmbeddedArticle::anchors($invalid) !== null) { throw new RuntimeException('Unsafe embedded layout accepted.'); }
}
foreach (['<p>Short</p>',$a.$text,'<p>Broken',''] as $invalid) {
    try { EmbeddedArticle::merge($design,$copy,$invalid); }
    catch (RuntimeException) { continue; }
    throw new RuntimeException('Unsafe or insufficient replacement accepted.');
}
echo "Embedded entry boundaries, independent IDs, malformed markup and short replacements passed.\n";
