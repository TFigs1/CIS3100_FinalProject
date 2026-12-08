<?php
require __DIR__.'/db.php';require_once __DIR__.'/includes/showcase.php';$viewer=currentUser();$owner=(int)$viewer['userid'];
function done(string $message,?string $id=null): never {$_SESSION['studio_message']=$message;redirect($id!==null?'project_detail.php?id='.$id:'projects.php');}
if($_SERVER['REQUEST_METHOD']!=='POST'||!validCsrf()){done('Invalid project request.');}
$action = field('action');
$publishOnCreate = showcaseEnabled() && $action === 'create' && field('project_public') === 'yes';
if ($publishOnCreate || (showcaseEnabled() && $action === 'publish')) {
    $publicTitle = showcaseText(field('public_title'), 120);
    $publicDescription = showcaseText(field('public_description'), 500);
    if ($publicTitle === null || $publicDescription === null || field('project_public') !== 'yes') {
        $id = field('id');
        done('Enter the public title and description and confirm sharing.', $action === 'publish' && ctype_digit($id) ? $id : null);
    }
}
if ($action === 'create') {
    $name = field('name');
    $client = field('client');
    $due = field('due_date');
    if ($name === '' || strlen($name) > 120 || strlen($client) > 120) { done('Invalid project name or client.'); }
    if ($due !== '') {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $due);
        if (!$date || $date->format('Y-m-d') !== $due) { done('Invalid due date.'); }
    }
    if ($publishOnCreate) { $pdo->beginTransaction(); }
    try {
        $stmt = $pdo->prepare('INSERT INTO projects(owner_id,name,client,due_date) VALUES(?,?,?,?) RETURNING id');
        $stmt->execute([$owner,$name,$client?:null,$due?:null]);
        $id = (int)$stmt->fetchColumn();
        if ($publishOnCreate) {
            if (!showcasePublishProject($pdo,$owner,$id,$publicTitle,$publicDescription)) {
                throw new RuntimeException('Could not publish the project.');
            }
            $pdo->commit();
        }
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        throw $error;
    }
    if ($publishOnCreate) { done('Project created and published to Showcase.', (string)$id); }
    done('Project created.');
}

if (showcaseEnabled() && in_array($action,['publish','unpublish'],true) && ctype_digit($id = field('id'))) {
    $updated = $action === 'publish'
        ? showcasePublishProject($pdo,$owner,(int)$id,$publicTitle,$publicDescription)
        : showcaseUnpublishProject($pdo,$owner,(int)$id);
    done($updated ? ($action === 'publish' ? 'Project published to Showcase.' : 'Project visibility set to private.') : 'Project unavailable.', $id);
}
if(field('action')==='status'&&ctype_digit(field('id'))&&in_array(field('status'),['planned','in_progress','completed'],true)){$stmt=$pdo->prepare('UPDATE projects SET status=? WHERE id=? AND owner_id=?');$stmt->execute([field('status'),field('id'),$owner]);done($stmt->rowCount()?'Project status updated.':'Project unavailable.');}
if(field('action')==='edit'&&ctype_digit(field('id'))&&in_array(field('status'),['planned','in_progress','completed'],true)){$id=field('id');$name=field('name');$client=field('client');$due=field('due_date');if($name===''||strlen($name)>120||strlen($client)>120){done('Invalid project name or client.',$id);}if($due!==''){$date=DateTimeImmutable::createFromFormat('!Y-m-d',$due);if(!$date||$date->format('Y-m-d')!==$due){done('Invalid due date.',$id);}}$stmt=$pdo->prepare('UPDATE projects SET name=?,client=?,due_date=?,status=? WHERE id=? AND owner_id=?');$stmt->execute([$name,$client?:null,$due?:null,field('status'),$id,$owner]);done($stmt->rowCount()?'Project updated.':'Project unavailable.',$stmt->rowCount()?$id:null);}
done('Invalid project request.');
