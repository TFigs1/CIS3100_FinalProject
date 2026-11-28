<?php
/** PostgreSQL-backed sessions, shared by every application replica. */
final class StudioSessionStore implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface {
    private ?string $lockedKey = null;
    public function __construct(private PDO $db,private int $ttl=1800) {}
    public function open(string $path,string $name): bool {return true;}
    private function key(string $id): string {return hash('sha256',$id);}
    private function lock(string $id): string {
        $key=$this->key($id);
        if($this->lockedKey===$key)return $key;
        $this->close();
        $s=$this->db->prepare('SELECT pg_advisory_lock(hashtextextended(CAST(? AS text),0))');$s->execute([$key]);$s->closeCursor();
        $this->lockedKey=$key;return $key;
    }
    public function close(): bool {
        if($this->lockedKey!==null){$s=$this->db->prepare('SELECT pg_advisory_unlock(hashtextextended(CAST(? AS text),0))');$s->execute([$this->lockedKey]);$s->closeCursor();$this->lockedKey=null;}
        return true;
    }
    public function validateId(string $id): bool {
        $key=$this->lock($id);$s=$this->db->prepare('SELECT 1 FROM studio_sessions WHERE session_key=? AND expires_at>now()');$s->execute([$key]);$valid=(bool)$s->fetchColumn();
        if(!$valid)$this->close();return $valid;
    }
    public function read(string $id): string|false {
        $key=$this->lock($id);$s=$this->db->prepare('SELECT session_data FROM studio_sessions WHERE session_key=? AND expires_at>now()');$s->execute([$key]);$data=$s->fetchColumn();
        return $data===false?'':(base64_decode($data,true)?:'');
    }
    public function write(string $id,string $data): bool {
        $key=$this->lock($id);
        $s=$this->db->prepare("INSERT INTO studio_sessions(session_key,session_data,expires_at) VALUES(?,?,now()+make_interval(secs=>CAST(? AS integer))) ON CONFLICT(session_key) DO UPDATE SET session_data=EXCLUDED.session_data,expires_at=EXCLUDED.expires_at");
        return $s->execute([$key,base64_encode($data),$this->ttl]);
    }
    public function destroy(string $id): bool {
        $key=$this->lock($id);$s=$this->db->prepare('DELETE FROM studio_sessions WHERE session_key=?');return $s->execute([$key]);
    }
    public function gc(int $max_lifetime): int|false {
        return $this->db->exec('DELETE FROM studio_sessions WHERE expires_at<=now()');
    }
    public function updateTimestamp(string $id,string $data): bool {return $this->write($id,$data);}
}

function initializeStudioSession(?PDO $database=null): void {
    if(PHP_SAPI==='cli'){$_SESSION=[];return;}
    if(session_status()!==PHP_SESSION_NONE)return;
    $cloud=getenv('ENV_MODE')==='gcp';
    ini_set('session.use_strict_mode','1');ini_set('session.use_only_cookies','1');
    ini_set('session.gc_maxlifetime','1800');
    if($database!==null){
        // A separate DB connection isolates session writes from application transactions.
        $database->exec("SET lock_timeout='15s'");
        ini_set('session.gc_probability','1');ini_set('session.gc_divisor','100');
        session_set_save_handler(new StudioSessionStore($database),true);
    }
    session_set_cookie_params(['lifetime'=>0,'httponly'=>true,'secure'=>$cloud||(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'),'samesite'=>'Lax','path'=>'/']);
    if(!session_start())throw new RuntimeException('Session unavailable');
}
