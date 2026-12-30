<?php
if (PHP_SAPI !== 'cli') {
    exit;
}
chdir(dirname(__DIR__));
require_once "Managers/UserPermissionManager.php";

function expectAccess($result, $case)
{
    if (!$result) {
        throw new RuntimeException($case);
    }
}

$groups = new class extends User {
    public function __construct() {}
    public function getGroupsPermissions($group_ID)
    {
        $rows = [];
        foreach (['Pedidos', 'Impressão', 'Conferência', 'Expedição', 'Estoques', 'Relatorios'] as $index => $name) {
            $rows[] = [
                'ID' => $index + 1, 'controller' => $name, 'read' => true,
                'write' => true, 'edit' => true, 'delete' => true
            ];
        }
        return $rows;
    }
};
$access = new class extends UserAccess {
    public $role;
    public $sectors = [1, 2, 3, 4, 5, 6];
    public $stocks = [37, 92];
    public function __construct() {}
    public function get(int $id)
    {
        return ['group_ID' => 12, 'role_code' => $this->role, 'scoped' => false,
            'sectors' => $this->sectors, 'stocks' => $this->stocks];
    }
};
$manager = function ($role) use ($access, $groups) {
    $access->role = $role;
    return new UserPermissionManager(['id' => 42], $groups, $access);
};
$legacy = $manager(null);
expectAccess($legacy->allowsStock(200) && $legacy->controller('Estoques')->canRead(), 'Grupo legado');
expectAccess(!$legacy->canOperation('order.create', 37), 'Sem perfil de pedidos');
$admin = $manager('admin');
expectAccess($admin->isAdmin() && $admin->allowsStock(200), 'Administrador');
$seller = $manager('seller');
expectAccess($seller->canOperation('order.create', 92), 'Criar pedido');
foreach (['order.read', 'order.edit', 'order.cancel', 'order.release'] as $action) {
    expectAccess($seller->canOperation($action, 37, 42), 'Pedido próprio');
    expectAccess(!$seller->canOperation($action, 37, 43), 'Pedido de outro vendedor');
    expectAccess(!$seller->canOperation($action, 37), 'Proprietário ausente');
}
expectAccess(!$seller->canOperation('order.create', 38), 'Estoque alheio');
expectAccess(!$seller->allowsStock('37 OR 1=1'), 'ID inválido');
expectAccess(!$seller->canOperation('dispatch', 37), 'Expedição por vendedor');
$supervisor = $manager('manager');
expectAccess($supervisor->canOperation('order.exception', 37), 'Exceção');
expectAccess(!$supervisor->canOperation('order.cancel', 37, 42), 'Cancelamento por gerente');
$logistics = $manager('logistics');
foreach (['print', 'pick', 'check', 'dispatch'] as $action) {
    expectAccess($logistics->canOperation($action, 92), 'Operação autorizada');
    expectAccess(!$logistics->canOperation($action, 93), 'Operação em outro estoque');
}
$access->sectors = [5];
expectAccess(!$manager('logistics')->canOperation('check', 37), 'Setor ausente');
$access->stocks = [];
expectAccess(!$manager('logistics')->allowsStock(37), 'Sem vínculo');
echo "BE-03 OK\n";
