<?php

require_once "Models/User.php";
require_once "Models/UserAccess.php";

class Permission
{
    private $read;
    private $write;
    private $delete;
    private $edit;

    public function __construct($read, $write, $delete, $edit)
    {
        $this->read = $read;
        $this->write = $write;
        $this->delete = $delete;
        $this->edit = $edit;
    }

    public function canRead()
    {
        return $this->read;
    }

    public function canWrite()
    {
        return $this->write;
    }

    public function canDelete()
    {
        return $this->delete;
    }

    public function canEdit()
    {
        return $this->edit;
    }
}

class UserPermissionManager
{
    private $permissions;
    private $user;
    private $access;

    public function __construct($user, $userModel = null, $accessModel = null)
    {
        $userModel ??= new User();
        $this->user = $user;
        $this->access = ($accessModel ?? new UserAccess())->get($user['id']);
        $permissions = $userModel->getGroupsPermissions($this->access['group_ID']);
        $this->permissions = [];
        foreach ($permissions as $permission) {
            if ($this->restricted() && !in_array((int) $permission['ID'], $this->access['sectors'], true)) {
                continue;
            }
            $name = $permission['controller'];
            $this->permissions[$name] = new Permission(
                $permission['read'], $permission['write'], $permission['delete'], $permission['edit']
            );
        }
    }

    public function isAdmin()
    {
        return $this->access['role_code'] === 'admin';
    }

    public function restricted()
    {
        return !$this->isAdmin() && ($this->access['scoped'] || $this->access['role_code'] !== null);
    }

    public function controller($name)
    {
        if ($this->isAdmin()) {
            return new Permission(true, true, true, true);
        }
        $name = ['Histórico' => 'Historico', 'Operações' => 'Operacoes'][$name] ?? $name;
        $alias = ['Historico' => 'Histórico', 'Operacoes' => 'Operações'][$name] ?? $name;
        return $this->permissions[$name] ?? $this->permissions[$alias] ?? new Permission(false, false, false, false);
    }

    public function stockIds()
    {
        return $this->restricted() ? $this->access['stocks'] : null;
    }

    public function allowsStock($id)
    {
        if (is_bool($id)) {
            return false;
        }
        $id = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
        return $id && (!$this->restricted() || in_array($id, $this->stockIds(), true));
    }

    // As colunas são definidas pelo controlador. Somente IDs inteiros do banco entram no filtro.
    public function stockFilter($column)
    {
        if (!$this->restricted()) {
            return '1';
        }
        return $this->stockIds() ? "$column IN (" . implode(',', $this->stockIds()) . ")" : '0';
    }

    public function movementFilter($alias)
    {
        if (!$this->restricted()) {
            return '1';
        }
        $from = $this->stockFilter("$alias.from_stock_ID");
        $to = $this->stockFilter("$alias.to_stock_ID");
        return "(($alias.from_stock_ID IS NULL OR $from) AND ($alias.to_stock_ID IS NULL OR $to)
            AND ($alias.from_stock_ID IS NOT NULL OR $alias.to_stock_ID IS NOT NULL))";
    }

    // O módulo de pedidos deverá fornecer o proprietário e o estoque lidos do banco
    // e validar a transição de status antes de executar a operação.
    public function canOperation(string $action, int $stock, ?int $owner = null): bool
    {
        $rules = [
            'order.read' => ['seller', 'Pedidos', 'canRead'],
            'order.create' => ['seller', 'Pedidos', 'canWrite'],
            'order.edit' => ['seller', 'Pedidos', 'canEdit'],
            'order.cancel' => ['seller', 'Pedidos', 'canDelete'],
            'order.release' => ['seller', 'Pedidos', 'canEdit'],
            'order.exception' => ['manager', 'Pedidos', 'canEdit'],
            'print' => ['logistics', 'Impressão', 'canWrite'],
            'pick' => ['logistics', 'Pedidos', 'canEdit'],
            'check' => ['logistics', 'Conferência', 'canWrite'],
            'dispatch' => ['logistics', 'Expedição', 'canWrite']
        ];
        if (!isset($rules[$action]) || !$this->allowsStock($stock)) {
            return false;
        }
        [$role, $sector, $permission] = $rules[$action];
        if ($this->isAdmin()) {
            return true;
        }
        if ($action === 'order.read' && in_array($this->access['role_code'], ['manager', 'logistics'], true)) {
            return (bool) $this->controller('Pedidos')->canRead();
        }
        return $this->access['role_code'] === $role && $this->controller($sector)->$permission()
            && ($role !== 'seller' || $action === 'order.create' || $owner === (int) $this->user['id']);
    }
}
