<?php
declare(strict_types=1);
require __DIR__.'/showcase.php';
function expect($ok, string $name): void {
    if (!$ok) { fwrite(STDERR,"FAIL: $name\n"); exit(1); }
    echo "PASS: $name\n";
}
$a = newShowcaseId();
expect(showcaseId($a) && $a !== newShowcaseId(), 'generated public IDs are usable and distinct');
expect(!showcaseId('not-an-id') && !showcaseId(['unexpected']), 'invalid ID types rejected');
expect(showcaseText('  Brief  ',100) === 'Brief', 'trimmed valid text');
expect(showcaseText("  ",100) === null && showcaseText(str_repeat('a',101),100) === null, 'empty and over-limit inputs rejected');
expect(showcaseText('Glasé',5) === 'Glasé' && showcaseText('Glasé',4) === null, 'UTF-8 character count');
expect(showcaseText("bad".chr(0)."input",100) === null, 'forbidden control character rejected');
expect(showcaseText("line one\nline two",50) !== null, 'textarea newlines allowed');
putenv('STUDIO_SHOWCASE');
expect(!showcaseEnabled(), 'flag defaults off');
expect(showcaseHome(['studio_preference'=>'buyer']) === 'dashboard.php', 'disabled Showcase keeps the original starting page');
putenv('STUDIO_SHOWCASE=1');
expect(showcaseEnabled(), 'explicit flag enables prototype');
expect(showcaseHome(['studio_preference'=>'buyer']) === 'showcase.php', 'buyer starts in the public Showcase');
expect(showcaseHome(['studio_preference'=>'artist']) === 'dashboard.php', 'artist starts in the private workspace');
expect(showcasePreference('admin') === null, 'registration preference cannot select an account role');
