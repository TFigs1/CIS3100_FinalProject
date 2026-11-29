<?php
/** Separate confident results from optional nearest-neighbor suggestions. */
function isKeywordQuery(string $mode,string $query): bool {
    return $mode==='text' && preg_match('/^[\p{L}\p{N}][\p{L}\p{N}-]*$/u',trim($query))===1;
}

function isDirectSearchMatch(array $asset): bool {
    return in_array($asset['direct_match']??false,[true,1,'1','t','true'],true);
}

function partitionSearchResults(array $candidates,bool $keyword,string $mode): array {
    $matches=[];$related=[];
    if(!$candidates)return [$matches,$related];
    if($mode==='crossmodal'){
        // Images have image embeddings; PDFs/audio have embeddings of their AI text.
        // Their cosine scores can have different distributions. Never let a high
        // text-derived score set the cutoff for visual candidates.
        $images=[];$textMatches=[];$textRelated=[];
        foreach($candidates as $asset){
            if(str_starts_with($asset['mime_type']??'','image/'))$images[]=$asset;
            elseif(isDirectSearchMatch($asset))$textMatches[]=$asset;
            else $textRelated[]=$asset;
        }
        $best=$images?max(array_map(fn($row)=>(float)$row['similarity'],$images)):0;
        $cutoff=max(0.20,$best-0.12);
        foreach($images as $asset){
            if(isDirectSearchMatch($asset)||(float)$asset['similarity']+1e-9 >= $cutoff)$matches[]=$asset;
            else $related[]=$asset;
        }
        return [array_merge($matches,$textMatches),array_merge($related,$textRelated)];
    }
    if($keyword){
        // A one-word content query should prioritize assets actually described by that word.
        // Stemming and token matching happen in PostgreSQL, not substring matching.
        foreach($candidates as $asset){
            $direct=isDirectSearchMatch($asset);
            if($direct)$matches[]=$asset;else $related[]=$asset;
        }
        return [$matches,$related];
    }
    // Similarity scores are model-dependent, not probabilities. These intentionally
    // conservative initial cutoffs can be calibrated with the actual portfolio.
    $best=max(array_map(fn($row)=>(float)$row['similarity'],$candidates));
    $minimum=$mode==='text'?0.50:0.20;
    $margin=$mode==='text'?0.07:0.12;
    $cutoff=max($minimum,$best-$margin);
    foreach($candidates as $asset){
        if((float)$asset['similarity']+1e-9 >= $cutoff)$matches[]=$asset;else $related[]=$asset;
    }
    return [$matches,$related];
}
