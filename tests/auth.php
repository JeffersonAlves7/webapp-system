<?php
// Execute com php tests/auth.php em um MySQL de teste com permissão para tabelas temporárias.
if (PHP_SAPI !== 'cli') {
    exit;
}
chdir(dirname(__DIR__));
require_once 'Managers/AuthManager.php';

function checkAuth($condition, $description)
{
    if (!$condition) {
        throw new RuntimeException($description);
    }
}

$db = new mysqli('127.0.0.1', getenv('TEST_DB_USER'), getenv('TEST_DB_PASSWORD'), getenv('TEST_DB_NAME'));
$db->set_charset('utf8mb4');
$db->query("CREATE TEMPORARY TABLE users (
    ID INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(30) NOT NULL UNIQUE,
    email VARCHAR(255) NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    active TINYINT DEFAULT 0,
    group_ID INT DEFAULT 99
) COLLATE utf8mb4_general_ci");

$users = new class($db) extends User {
    public function __construct($db)
    {
        $this->db = $db;
    }
};

$hash = password_hash('senha antiga', PASSWORD_BCRYPT);
$stmt = $db->prepare("INSERT INTO users (username, email, password, active) VALUES ('ana', 'ana@exemplo.test', ?, 1)");
$stmt->bind_param('s', $hash);
$stmt->execute();
foreach (['ana', 'ANA@exemplo.test'] as $identifier) {
    $user = $users->login($identifier, 'senha antiga');
    checkAuth($user['password'] === $hash, 'Login legado e hash original');
}
checkAuth($users->login('ana', 'errada') === null, 'Senha incorreta');
checkAuth($users->register('bia', null, 'senha'), 'Cadastro sem e-mail');
checkAuth($users->register('0', '  ', 'senha'), 'Segundo cadastro sem e-mail');
checkAuth($users->login('bia', 'senha') === false, 'Conta inativa');
checkAuth($users->login('', 'senha') === null, 'Identificador vazio');
$db->query("UPDATE users SET active = 1");
$user = $users->login('bia', 'senha');
checkAuth($user['email'] === null && $user['group_ID'] == 99, 'E-mail nulo e grupo padrão');
checkAuth($users->register('leo', 'leo@exemplo.test', 'senha'), 'Cadastro com e-mail');
foreach ([['ANA', null], ['novo', 'ANA@exemplo.test'], ['ana@exemplo.test', null],
          ['novo', 'bia'], ['x@exemplo.test', 'X@exemplo.test']] as [$name, $email]) {
    checkAuth(!$users->register($name, $email, 'senha'), 'Identificador conflitante');
}
$db->query("UPDATE users SET username = 'ana@exemplo.test' WHERE username = 'bia'");
checkAuth($users->login('ana@exemplo.test', 'senha antiga')['username'] === 'ana', 'Prioridade do e-mail legado');
checkAuth($users->login('ana@exemplo.test', 'senha') === null, 'Sem segunda tentativa em outra conta');
$zero = $users->login('0', 'senha');
$_SESSION['auth_user_id'] = $zero['ID'];
$_COOKIE = ['user_id' => $zero['ID'], 'user_name' => '0'];
checkAuth(AuthManager::isLoggedIn($users) && AuthManager::getUser($users)['email'] === null, 'Cookies sem e-mail');
$ana = $users->login('ana', 'senha antiga');
$_SESSION['auth_user_id'] = $ana['ID'];
$_COOKIE = ['user_id' => $ana['ID'], 'user_name' => 'ana', 'user_email' => $ana['email']];
checkAuth(AuthManager::getUser($users)['email'] === $_COOKIE['user_email'], 'Cookies antigos');
unset($_SESSION['auth_user_id']);
checkAuth(!AuthManager::isLoggedIn($users), 'Cookies sem sessão autenticada');
unset($_COOKIE['user_id']);
checkAuth(!AuthManager::isLoggedIn($users), 'Identidade incompleta');
$_SESSION['auth_user_id'] = 999999;
$_COOKIE = ['user_id' => '999999', 'user_name' => 'antigo'];
checkAuth(!AuthManager::isLoggedIn($users) && !isset($_COOKIE['user_id']), 'Conta inexistente');
$_SESSION['auth_user_id'] = $ana['ID'];
$_COOKIE = ['user_id' => $ana['ID'], 'user_name' => 'antigo'];
checkAuth(!AuthManager::isLoggedIn($users), 'ID reutilizado');
$db->query("UPDATE users SET active = 0 WHERE username = 'ana'");
$_SESSION['auth_user_id'] = $ana['ID'];
$_COOKIE = ['user_id' => $ana['ID'], 'user_name' => 'ana'];
checkAuth(!AuthManager::isLoggedIn($users), 'Conta desativada após login');
echo "BE-02 OK\n";
