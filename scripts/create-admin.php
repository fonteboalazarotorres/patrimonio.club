<?php
declare(strict_types=1);
/**
 * Create the first administrator and reserve Founder membership PM-0000.
 * Required: DATABASE_URL, ADMIN_NAME, ADMIN_EMAIL, ADMIN_PASSWORD (14+ chars).
 */
$url=getenv('DATABASE_URL');$name=getenv('ADMIN_NAME');$email=strtolower((string)getenv('ADMIN_EMAIL'));$password=getenv('ADMIN_PASSWORD');
if(!$url||!$name||!$email||!$password||strlen($password)<14){fwrite(STDERR,"Configure DATABASE_URL, ADMIN_NAME, ADMIN_EMAIL e ADMIN_PASSWORD (mínimo 14 caracteres).\n");exit(1);}
$u=parse_url($url);
$pdo=new PDO('pgsql:host='.$u['host'].';port='.($u['port']??5432).';dbname='.ltrim($u['path'],'/').';sslmode=require',rawurldecode($u['user']??''),rawurldecode($u['pass']??''),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->beginTransaction();
$hash=password_hash($password,PASSWORD_DEFAULT);
$q=$pdo->prepare("INSERT INTO users(name,email,password_hash,role,status) VALUES(:n,:e,:p,'admin','active') ON CONFLICT(email) DO UPDATE SET name=EXCLUDED.name,password_hash=EXCLUDED.password_hash,role='admin',status='active' RETURNING id");
$q->execute(['n'=>$name,'e'=>$email,'p'=>$hash]);$uid=(int)$q->fetchColumn();
$q=$pdo->prepare("INSERT INTO memberships(user_id,membership_number,tier,status) VALUES(:u,'PM-0000','Founder','active') ON CONFLICT(user_id) DO UPDATE SET membership_number='PM-0000',tier='Founder',status='active'");
$q->execute(['u'=>$uid]);
$pdo->commit();
echo "Administrador criado/atualizado e matrícula Founder PM-0000 reservada.\n";
