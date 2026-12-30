<?php
require_once "Models/Model.php";

class UserAccess extends Model
{
    public function get(int $id)
    {
        $stmt = $this->db->prepare("SELECT u.group_ID, u.scoped, g.role_code
            FROM users u LEFT JOIN permission_groups g ON g.ID = u.group_ID WHERE u.ID = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $access = $stmt->get_result()->fetch_assoc();
        if (!$access) {
            throw new InvalidArgumentException("Usuário inexistente");
        }

        $access['sectors'] = $this->ids("SELECT controller_ID FROM user_sectors WHERE user_ID = ?", $id);
        $access['stocks'] = $this->ids("SELECT stock_ID FROM user_stocks WHERE user_ID = ?", $id);
        return $access;
    }

    private function ids($sql, $id)
    {
        $stmt = $this->db->prepare($sql);
        $stmt->bind_param("i", $id);
        $stmt->execute();
        return array_map('intval', array_column($stmt->get_result()->fetch_all(), 0));
    }

    public function options()
    {
        return [
            'groups' => $this->db->query("SELECT ID, name, role_code FROM permission_groups")->fetch_all(MYSQLI_ASSOC),
            'sectors' => $this->db->query("SELECT ID, name FROM controllers")->fetch_all(MYSQLI_ASSOC),
            'stocks' => $this->db->query("SELECT ID, name FROM stocks")->fetch_all(MYSQLI_ASSOC)
        ];
    }

    public function replace(int $id, int $group, array $sectors, array $stocks)
    {
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare("SELECT ID FROM users WHERE ID = ? FOR UPDATE");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            if (!$stmt->get_result()->fetch_assoc()) {
                throw new InvalidArgumentException("Usuário inexistente");
            }
            $stmt = $this->db->prepare("SELECT role_code FROM permission_groups WHERE ID = ? FOR UPDATE");
            $stmt->bind_param("i", $group);
            $stmt->execute();
            $profile = $stmt->get_result()->fetch_assoc();
            if (!$profile) {
                throw new InvalidArgumentException("Grupo inexistente");
            }
            $admin = $profile['role_code'] === 'admin';
            if ($admin ? ($sectors || $stocks) : (!$sectors || !$stocks)) {
                throw new InvalidArgumentException("Informe setores e estoques para o perfil selecionado");
            }
            $scoped = !$admin;
            $stmt = $this->db->prepare("UPDATE users SET group_ID = ?, scoped = ? WHERE ID = ?");
            $stmt->bind_param("iii", $group, $scoped, $id);
            $stmt->execute();

            $this->replaceLinks("user_sectors", "controller_ID", $id, $sectors);
            $this->replaceLinks("user_stocks", "stock_ID", $id, $stocks);
            $this->db->commit();
        } catch (Throwable $error) {
            $this->db->rollback();
            throw $error;
        }
    }

    private function replaceLinks($table, $column, $id, array $values)
    {
        $stmt = $this->db->prepare("DELETE FROM $table WHERE user_ID = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $stmt = $this->db->prepare("INSERT INTO $table (user_ID, $column) VALUES (?, ?)");
        foreach ($values as $value) {
            if (!is_int($value) || $value < 1) {
                throw new InvalidArgumentException("Identificador inválido");
            }
            $stmt->bind_param("ii", $id, $value);
            $stmt->execute();
        }
    }
}
