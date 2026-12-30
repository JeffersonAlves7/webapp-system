<?php
require_once "Managers/AuthManager.php";
require_once "Managers/UserPermissionManager.php";
require_once "Controllers/_Viewer.php";

class _Controller extends _Viewer
{
    protected $user;
    protected $userPermissionManager;
    protected $controller_name;

    public function __construct($controller_name = null)
    {
        if (!isset($_SESSION)) {
            session_start();
        }

        $user = AuthManager::checkLogin();
        $this->controller_name = $controller_name;
        $this->user = $user;
        $this->userPermissionManager = new UserPermissionManager($user);
    }

    protected function deny()
    {
        http_response_code(403);
        exit("Acesso negado");
    }

    protected function requireId($id)
    {
        $number = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
        if (!$number || is_bool($id)) {
            $this->deny();
        }
        return $number;
    }

    protected function filterText($value)
    {
        return Database::getInstance()->escapeString($value);
    }

    protected function requireStock($id)
    {
        if (!$this->userPermissionManager->allowsStock($id)) {
            $this->deny();
        }
        return (int) $id;
    }

    protected function requireGlobalAccess()
    {
        if ($this->userPermissionManager->restricted()) {
            $this->deny();
        }
    }

    protected function nestHeaders($url)
    {
        $key = getenv("ATTUS_INTERNAL_KEY");
        if (!$key) {
            throw new RuntimeException("Chave de integração ausente");
        }
        $path = parse_url($url, PHP_URL_PATH);
        $query = parse_url($url, PHP_URL_QUERY);
        $target = $path . ($query === null ? '' : "?$query");
        $identity = $this->user['id'] . ':' . time();
        $signature = hash_hmac('sha256', "$identity:GET:$target", $key);
        return ["X-Attus-Identity: $identity", "X-Attus-Signature: $signature"];
    }

    protected function verifyWritePermission($controller_name = null)
    {
        if (
            !$this->userPermissionManager->controller(
                $controller_name ?? $this->controller_name
            )->canWrite()
        ) {
            $this->deny();
        }
    }

    protected function verifyDeletePermission($controller_name = null)
    {
        if (
            !$this->userPermissionManager->controller(
                $controller_name ?? $this->controller_name
            )->canDelete()
        ) {
            $this->deny();
        }
    }

    protected function verifyReadPermission($controller_name = null)
    {
        if (
            !$this->userPermissionManager->controller(
                $controller_name ?? $this->controller_name
            )->canRead()
        ) {
            $this->deny();
        }
    }

    protected function verifyEditPermission($controller_name = null)
    {
        if (
            !$this->userPermissionManager->controller(
                $controller_name ?? $this->controller_name
            )->canEdit()
        ) {
            $this->deny();
        }
    }
}
