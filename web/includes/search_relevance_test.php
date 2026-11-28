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
