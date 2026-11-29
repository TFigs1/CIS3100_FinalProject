<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/search_relevance.php';
function check($condition,string $description): void {if(!$condition){fwrite(STDERR,"FAIL: $description\n");exit(1);}echo "PASS: $description\n";}
$samples=[['id'=>'clear-vase','similarity'=>0.666,'direct_match'=>true],['id'=>'red-vase','similarity'=>0.654,'direct_match'=>'t'],['id'=>'goblet','similarity'=>0.590,'direct_match'=>false],['id'=>'wine-glass','similarity'=>0.573,'direct_match'=>'f'],['id'=>'goblets','similarity'=>0.569,'direct_match'=>false]];
[$matches,$related]=partitionSearchResults($samples,isKeywordQuery('text','vase'),'text');
check(array_column($matches,'id')===['clear-vase','red-vase'],'vase query returns the two direct matches');
check(count($related)===3,'goblets are optional broader suggestions');
[$matches,$related]=partitionSearchResults($samples,false,'text');
check(count($matches)===2&&count($related)===3,'descriptive text separates near-best candidates');
[$matches,$related]=partitionSearchResults([['id'=>'weak','similarity'=>0.28]],false,'text');
check(!$matches&&count($related)===1,'weak candidates are not promoted to best matches');
check(isKeywordQuery('text','vases')&&!isKeywordQuery('text','red glass vase')&&!isKeywordQuery('crossmodal','vase'),'keyword rule only applies to single-term semantic text searches');
[$matches,$related]=partitionSearchResults([],true,'text');check(!$matches&&!$related,'empty library handled');
$mixed=[
    ['id'=>'audio-test','mime_type'=>'audio/mpeg','similarity'=>0.462,'direct_match'=>false],
    ['id'=>'goblets-pdf','mime_type'=>'application/pdf','similarity'=>0.450,'direct_match'=>'f'],
    ['id'=>'glass-image','mime_type'=>'image/jpeg','similarity'=>0.310,'direct_match'=>false],
    ['id'=>'unrelated-image','mime_type'=>'image/png','similarity'=>0.170,'direct_match'=>false]
];
[$matches,$related]=partitionSearchResults($mixed,false,'crossmodal');
check(array_column($matches,'id')===['glass-image'],'higher text-derived audio similarity does not suppress a relevant image');
check(array_column($related,'id')===['unrelated-image','audio-test','goblets-pdf'],'weak or unsupported matches remain accessible as broader candidates');
$mixed[1]['direct_match']='t';
[$matches,$related]=partitionSearchResults($mixed,false,'crossmodal');
check(array_column($matches,'id')===['glass-image','goblets-pdf'],'a directly matching document is still returned alongside images');
$mixed[0]['direct_match']=true;
[$matches,$related]=partitionSearchResults([$mixed[0]],false,'crossmodal');
check(array_column($matches,'id')===['audio-test']&&!$related,'audio with a direct text match remains searchable');
$mixed[0]['direct_match']=false;
[$matches,$related]=partitionSearchResults([$mixed[0]],false,'crossmodal');
check(!$matches&&count($related)===1,'unrelated audio alone is not a best match');
[$matches,$related]=partitionSearchResults([['id'=>'same-image','mime_type'=>'image/jpeg','similarity'=>0.99],['id'=>'other-image','mime_type'=>'image/png','similarity'=>0.30]],false,'image');
check(array_column($matches,'id')===['same-image']&&count($related)===1,'image similarity ranking is unchanged');
