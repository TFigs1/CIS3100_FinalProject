<?php
require_once __DIR__.'/cloud.php';

/** Owner-scoped recovery. No automatic paid retries beyond worker limits. */
function recoverCloudAsset(PDO $pdo,string $id,int $owner): string {
    $s=$pdo->prepare("SELECT size_bytes,object_generation,status,COALESCE(updated_at<now()-interval '2 minutes',false) AS stale FROM assets WHERE id=? AND owner_id=?");
    $s->execute([$id,$owner]);$asset=$s->fetch();
    if(!$asset||!($asset['status']==='failed'||($asset['status']==='queued'&&in_array($asset['stale'],[true,1,'1','t','true'],true))))return 'The asset is not eligible for recovery yet. Wait at least two minutes for a queued upload.';
    try{$info=cloudOriginalInfo($id);}catch(Throwable $e){error_log('Cloud object metadata unavailable');return 'Could not check the original file. Please try again later.';}
    if($info===null){
        $s=$pdo->prepare("UPDATE assets SET status='failed',error_message='Original object was not finalized; upload the file again',updated_at=now() WHERE id=? AND owner_id=? AND object_generation IS NULL AND (status='failed' OR (status='queued' AND updated_at<now()-interval '2 minutes'))");$s->execute([$id,$owner]);
        return 'The original file is not present in Cloud Storage. Upload it again if needed.';
    }
    if($info['size']!==(int)$asset['size_bytes']||($asset['object_generation']!==null&&$asset['object_generation']!==$info['generation']))return 'The stored file does not match the original asset record. Recovery was not attempted.';
    $generation=$info['generation'];
    // The conditional update prevents two sessions from queuing the same recovery.
    $s=$pdo->prepare("UPDATE assets SET status='queued',attempts=0,object_generation=?,processing_token=NULL,lease_until=NULL,error_message=NULL,updated_at=now()
        WHERE id=? AND owner_id=? AND object_generation IS NOT DISTINCT FROM CAST(? AS text) AND (status='failed' OR (status='queued' AND updated_at<now()-interval '2 minutes'))");
    $s->execute([$generation,$id,$owner,$asset['object_generation']]);
    if($s->rowCount()!==1)return 'The asset status changed. No additional retry was queued.';
    try{cloudPublishRetry($id,$generation);return 'Recovery queued. Processing will update automatically.';}
    catch(Throwable $e){
        // A successful delivery may have raced a network failure. Never overwrite an
        // already claimed job; an uncertain delivery is recoverable by the worker.
        $s=$pdo->prepare("UPDATE assets SET status='failed',error_message='Retry notification could not be confirmed',updated_at=now() WHERE id=? AND owner_id=? AND object_generation=? AND status='queued' AND processing_token IS NULL AND attempts=0");
        $s->execute([$id,$owner,$generation]);error_log('Cloud retry publish could not be confirmed');
        return 'The retry was not confirmed. Check the asset status before trying again.';
    }
}
