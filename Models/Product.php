<?php
require_once "Models/Model.php";

class Product extends Model
{
    private $MAX_LIMIT = 100;

    public function getAll(int $page = 1, int $limit = 50, $where = 1)
    {
        if ($page <= 0) {
            $page = 1;
        }

        if ($limit > $this->MAX_LIMIT) {
            $limit = $this->MAX_LIMIT;
        }

        $offset = ($page - 1) * $limit;

        $sql = "SELECT 
                    p.*, 
                    lc.name as container_name,
                    pc.arrival_date as entry_date
                FROM products p
            INNER JOIN products_in_container pc 
                ON pc.product_ID = p.ID
            INNER JOIN lote_container lc 
                ON lc.ID = pc.container_ID
            WHERE pc.ID = (
                SELECT MAX(pc2.ID) 
                FROM products_in_container pc2 
                WHERE pc2.product_ID = p.ID
            )
            AND $where
            ORDER BY p.created_at DESC
            LIMIT $limit OFFSET $offset";

        $products = $this->db->query($sql);

        $pageCount = ceil($this->db->query("SELECT COUNT(DISTINCT p.ID) as count FROM products p 
            INNER JOIN products_in_container pc ON pc.product_ID = p.ID
            INNER JOIN lote_container lc ON lc.ID = pc.container_ID
            WHERE $where")->fetch_assoc()["count"] / $limit);

        return array(
            "products" => $products,
            "pageCount" => $pageCount
        );
    }


    public function create($code, $ean, $importer, $description, $chinese_description)
    {
        return Product::createStatic($this->db, $code, $ean, $importer, $description, $chinese_description);
    }

    public static function createStatic($db, $code, $ean, $importer, $description, $chinese_description)
    {
        $stmt = $db->prepare("SELECT * FROM `products` WHERE `code` = ? AND `importer` = ? LIMIT 1");
        $stmt->bind_param("ss", $code, $importer);
        $stmt->execute();
        $product_result = $stmt->get_result();

        if ($product_result->num_rows > 0) {
            $existing_product = $product_result->fetch_assoc();
            return $existing_product['ID'];
        }

        $ean_string = isset($ean) && $ean != "" ? $ean : null;
        $description_string = isset($description) && $description != "" ? $description : null;
        $chinese_description_string = isset($chinese_description) && $chinese_description != "" ? $chinese_description : null;

        $stmt = $db->prepare("
            INSERT INTO `products`
            (
                `code`, 
                `ean`, 
                `importer`, 
                `description`, 
                `chinese_description`
            ) VALUES 
            (?, ?, ?, ?, ?)
        ");

        $stmt->bind_param("sssss", $code, $ean_string, $importer, $description_string, $chinese_description_string);

        if ($stmt->execute()) {
            return $stmt->insert_id; // Retorna o ID do produto inserido
        } else {
            return false; // Retorna false em caso de falha
        }
    }

    public function update($id, $code, $ean, $importer, $description, $chinese_description)
    {
        $fieldsToUpdate = array();

        if (!empty($code)) {
            $fieldsToUpdate[] = "code = '$code'";
        }
        if (!empty($ean)) {
            $fieldsToUpdate[] = "ean = '$ean'";
        }
        if (!empty($importer)) {
            $fieldsToUpdate[] = "importer = '$importer'";
        }
        if (!empty($description)) {
            $fieldsToUpdate[] = "description = '$description'";
        }
        if (!empty($chinese_description)) {
            $fieldsToUpdate[] = "chinese_description = '$chinese_description'";
        }

        if (!empty($fieldsToUpdate)) {
            $fieldsString = implode(", ", $fieldsToUpdate);

            $sql = "UPDATE `products` SET $fieldsString WHERE ID = $id";

            $this->db->query($sql);

            return true;
        } else {
            return false;
        }
    }

    public function delete($id)
    {
        $sql = "DELETE FROM `products` WHERE `ID` = $id";
        return $this->db->query($sql);
    }

    public function byId($id)
    {
        $result = $this->db->query("SELECT * FROM `products` WHERE `ID` = $id");
        return $result;
    }

    /**
     * Função utilizada para autocompletar inputs onde o usuário escreve o código ou ean na aba Lancamento.
     */
    public function findAllByCodeOrEan($code_or_ean, $limit = 10, $scope = "1")
    {
        $sql = "SELECT p.* FROM products p WHERE (p.code LIKE ? OR p.ean LIKE ?)";
        if ($scope !== "1") {
            $sql .= " AND EXISTS (SELECT 1 FROM products_in_container pc WHERE pc.product_ID = p.ID AND $scope)";
        }
        $sql .= " LIMIT ?";
        $stmt = $this->db->prepare($sql);
        $prefix = $code_or_ean . '%';
        $stmt->bind_param('ssi', $prefix, $prefix, $limit);
        $stmt->execute();
        return $stmt->get_result();
    }

    public function hasVisibleStock(int $id, $filter)
    {
        return $this->db->query("SELECT 1 FROM quantity_in_stock WHERE product_ID = $id AND $filter LIMIT 1")->num_rows > 0;
    }

    public function quantityInStockById($id, ?array $stockIds = null)
    {
        // A consulta restrita não cria saldos em outros estoques.
        $stocks = $stockIds === null
            ? $this->db->query("SELECT ID FROM stocks")->fetch_all(MYSQLI_ASSOC)
            : [];

        foreach ($stocks as $row) {
            $stockID = (int) $row['ID'];

            // Verificar se já existe registro para esse produto nesse estoque
            $check = $this->db->query("SELECT ID 
            FROM quantity_in_stock 
            WHERE product_ID = $id 
              AND stock_ID = $stockID 
            LIMIT 1");

            if ($check->num_rows == 0) {
                // Criar registro se não existir
                $this->db->query("INSERT INTO quantity_in_stock (`product_ID`, `stock_ID`) 
                VALUES ($id, $stockID)");
            }
        }

        // Retornar todos os registros do produto com nome do estoque
        $sql = "SELECT qs.*, s.name as stock_name 
        FROM `quantity_in_stock` qs 
        INNER JOIN `stocks` s ON s.ID = qs.stock_ID
        WHERE qs.product_ID = $id";
        if ($stockIds !== null) {
            $sql .= $stockIds ? " AND qs.stock_ID IN (" . implode(',', array_map('intval', $stockIds)) . ")" : " AND 0";
        }

        return $this->db->query($sql);
    }


    public function changeLocation($product_id, $stock_id, $location)
    {
        $stmt = $this->db->prepare("UPDATE quantity_in_stock SET location = ? WHERE product_ID = ? AND stock_ID = ?");
        $stmt->bind_param("sii", $location, $product_id, $stock_id);
        return $stmt->execute();
    }

    public function archive($id)
    {
        $sql = "UPDATE `products` SET `is_active` = 0 WHERE `ID` = $id";
        return $this->db->query($sql);
    }
}
