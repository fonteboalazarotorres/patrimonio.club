<?php
declare(strict_types=1);

/**
 * PATRIMÔNIO API — PHP 8.2+ / PostgreSQL
 * Stateless bearer token stored in HttpOnly cookie; no filesystem sessions.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

function respond(int $status, array $data): never {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function envv(string $key, ?string $default=null): ?string {
    $v=getenv($key);
    return $v===false ? $default : $v;
}
function db(): PDO {
    static $pdo=null;
    if ($pdo instanceof PDO) return $pdo;
    $url=envv('DATABASE_URL');
    if (!$url) respond(503,['error'=>'DATABASE_URL não configurada.']);
    $u=parse_url($url);
    if (!$u || empty($u['host']) || empty($u['path'])) respond(500,['error'=>'DATABASE_URL inválida.']);
    $dsn='pgsql:host='.$u['host'].';port='.($u['port']??5432).';dbname='.ltrim($u['path'],'/').';sslmode=require';
    $pdo=new PDO($dsn, rawurldecode($u['user']??''), rawurldecode($u['pass']??''), [
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES=>false
    ]);
    return $pdo;
}
function body(): array {
    $raw=file_get_contents('php://input');
    $data=json_decode($raw ?: '{}',true);
    return is_array($data)?$data:[];
}
function clean(string $v,int $max=500): string {
    $v=trim($v);
    return mb_substr($v,0,$max);
}
function token_user(): ?array {
    $token=$_COOKIE['patrimonio_session']??'';
    if (!is_string($token) || strlen($token)<40) return null;
    $q=db()->prepare("SELECT u.id,u.name,u.email,u.role,u.status,m.membership_number,m.tier,m.status AS membership_status FROM auth_sessions s JOIN users u ON u.id=s.user_id LEFT JOIN memberships m ON m.user_id=u.id WHERE s.token_hash=:h AND s.expires_at>NOW() AND u.status='active' LIMIT 1");
    $q->execute(['h'=>hash('sha256',$token)]);
    return $q->fetch() ?: null;
}
function require_user(): array {
    $u=token_user();
    if (!$u) respond(401,['error'=>'Autenticação necessária.']);
    return $u;
}
function require_admin(): array {
    $u=require_user();
    if ($u['role']!=='admin') respond(403,['error'=>'Acesso administrativo não autorizado.']);
    return $u;
}
function set_token(int $userId): void {
    $token=bin2hex(random_bytes(32));
    $q=db()->prepare("INSERT INTO auth_sessions(user_id,token_hash,expires_at) VALUES(:u,:h,NOW()+INTERVAL '14 days')");
    $q->execute(['u'=>$userId,'h'=>hash('sha256',$token)]);
    setcookie('patrimonio_session',$token,[
        'expires'=>time()+1209600,'path'=>'/','secure'=>(!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off') || (($_SERVER['HTTP_X_FORWARDED_PROTO']??'')==='https'),
        'httponly'=>true,'samesite'=>'Lax'
    ]);
}
function public_user(array $u): array {
    return ['id'=>(int)$u['id'],'name'=>$u['name'],'email'=>$u['email'],'role'=>$u['role'],
        'membership'=>isset($u['membership_number'])?['number'=>$u['membership_number'],'tier'=>$u['tier'],'status'=>$u['membership_status']]:null];
}
$method=$_SERVER['REQUEST_METHOD']??'GET';
$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
try {
    $pdo=db();
    if ($method==='GET' && $path==='/api/health') respond(200,['ok'=>true,'service'=>'patrimonio-api','database'=>'connected']);
    if ($method==='POST' && $path==='/api/applications') {
        $d=body();
        $name=clean((string)($d['name']??''),160);
        $email=strtolower(clean((string)($d['email']??''),190));
        $country=clean((string)($d['country']??''),100);
        $profession=clean((string)($d['profession']??''),120);
        $occupation=clean((string)($d['occupation']??''),160);
        $interests=clean((string)($d['interests']??''),500);
        $reason=clean((string)($d['reason']??''),3000);
        if ($name==='' || !filter_var($email,FILTER_VALIDATE_EMAIL) || $country==='' || $profession==='' || $reason==='') respond(422,['error'=>'Preencha os campos obrigatórios com dados válidos.']);
        $q=$pdo->prepare("INSERT INTO applications(name,email,country,profession,occupation,interests,reason,status) VALUES(:n,:e,:c,:p,:o,:i,:r,'pending') RETURNING id,created_at");
        try {$q->execute(['n'=>$name,'e'=>$email,'c'=>$country,'p'=>$profession,'o'=>$occupation,'i'=>$interests,'r'=>$reason]);}
        catch(PDOException $e){if($e->getCode()==='23505') respond(409,['error'=>'Já existe uma candidatura registrada com este e-mail.']); throw $e;}
        $a=$q->fetch();
        respond(201,['message'=>'Candidatura recebida. A equipe fará a análise.','application'=>['id'=>(int)$a['id'],'created_at'=>$a['created_at']]]);
    }
    if ($method==='POST' && $path==='/api/login') {
        $d=body(); $email=strtolower(clean((string)($d['email']??''),190)); $password=(string)($d['password']??'');
        $q=$pdo->prepare("SELECT id,name,email,password_hash,role,status FROM users WHERE email=:e LIMIT 1");
        $q->execute(['e'=>$email]); $u=$q->fetch();
        if (!$u || $u['status']!=='active' || !password_verify($password,$u['password_hash'])) respond(401,['error'=>'E-mail ou senha inválidos.']);
        set_token((int)$u['id']);
        $q=$pdo->prepare("SELECT u.id,u.name,u.email,u.role,u.status,m.membership_number,m.tier,m.status AS membership_status FROM users u LEFT JOIN memberships m ON m.user_id=u.id WHERE u.id=:id");
        $q->execute(['id'=>$u['id']]); respond(200,['user'=>public_user($q->fetch())]);
    }
    if ($method==='GET' && $path==='/api/me') {
        $u=require_user(); respond(200,['user'=>public_user($u)]);
    }
    if ($method==='POST' && $path==='/api/logout') {
        $token=$_COOKIE['patrimonio_session']??'';
        if ($token) {$q=$pdo->prepare("DELETE FROM auth_sessions WHERE token_hash=:h");$q->execute(['h'=>hash('sha256',$token)]);}
        setcookie('patrimonio_session','',['expires'=>1,'path'=>'/','httponly'=>true,'samesite'=>'Lax']);
        respond(200,['message'=>'Sessão encerrada.']);
    }
    if ($method==='GET' && $path==='/api/admin/applications') {
        require_admin();
        $rows=$pdo->query("SELECT id,name,email,country,profession,occupation,interests,reason,status,admin_note,created_at FROM applications ORDER BY created_at DESC LIMIT 200")->fetchAll();
        respond(200,['applications'=>$rows]);
    }
    if ($method==='POST' && preg_match('#^/api/admin/applications/([0-9]+)/decision$#',$path,$m)) {
        require_admin(); $d=body(); $decision=$d['status']??'';
        if (!in_array($decision,['approved','rejected','needs_info'],true)) respond(422,['error'=>'Decisão inválida.']);
        $id=(int)$m[1]; $pdo->beginTransaction();
        $q=$pdo->prepare("SELECT * FROM applications WHERE id=:id FOR UPDATE");$q->execute(['id'=>$id]);$a=$q->fetch();
        if (!$a) {$pdo->rollBack();respond(404,['error'=>'Candidatura não encontrada.']);}
        $pdo->prepare("UPDATE applications SET status=:s,admin_note=:n,reviewed_by=:u,reviewed_at=NOW() WHERE id=:id")
            ->execute(['s'=>$decision,'n'=>clean((string)($d['note']??''),3000),'u'=>require_admin()['id'],'id'=>$id]);
        $membership=null;
        if ($decision==='approved') {
            $q=$pdo->prepare("SELECT id FROM users WHERE email=:e");$q->execute(['e'=>$a['email']]);$existing=$q->fetch();
            if (!$existing) {
                $temp=password_hash(bin2hex(random_bytes(24)),PASSWORD_DEFAULT);
                $q=$pdo->prepare("INSERT INTO users(name,email,password_hash,role,status) VALUES(:n,:e,:p,'member','invited') RETURNING id");
                $q->execute(['n'=>$a['name'],'e'=>$a['email'],'p'=>$temp]);$uid=(int)$q->fetchColumn();
                // Number allocation is serialized by a PostgreSQL sequence.
                $number=(int)$pdo->query("SELECT nextval('membership_number_seq')")->fetchColumn();
                $membershipNo='PM-'.str_pad((string)$number,4,'0',STR_PAD_LEFT);
                $pdo->prepare("INSERT INTO memberships(user_id,membership_number,tier,status) VALUES(:u,:n,'Private Member','pending_activation')")
                    ->execute(['u'=>$uid,'n'=>$membershipNo]);
                $membership=$membershipNo;
            }
        }
        $pdo->commit(); respond(200,['message'=>'Candidatura atualizada.','membership_number'=>$membership]);
    }
    respond(404,['error'=>'Endpoint não encontrado.']);
} catch(Throwable $e) {
    error_log('PATRIMONIO API: '.$e->getMessage());
    respond(500,['error'=>'Erro interno. Verifique a configuração do banco e os logs do servidor.']);
}
