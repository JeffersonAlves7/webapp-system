<?php
require_once "Models/Database.php";
require_once "Managers/AuthManager.php";

class Lancamento
{
    private $db;
    private $MAX_LIMIT = 100;

    public function __construct($db = null)
    {
        // Não extendi a classe Model por conta das transactions. Nesses casos é melhor abrir uma nova conexão.
        if ($db) {
            $this->db = $db;
        } else {
            $this->db = new Database();
        }
    }

    public function criarEntrada(
        $product_ID,
        $quantidade,
        $lote_container,
        $to_stock = 1,
        $observacao = null
    ) {
        if (!$this->canOperate($product_ID, "Entrada", $quantidade)) {
            throw new Exception("Essa operação já foi realizada. Aguarde alguns segundos e recarregue a página");
        }

        $lote_container = $this->db->escapeString($lote_container);
        // Verificando se o lote container já existe no banco de dados
        $sql = "SELECT `ID` FROM `lote_container` WHERE `name` = '$lote_container'";
        $result = $this->db->query($sql);

        // Se ele não existir, crie-o
        if ($result->num_rows == 0) {
            $sql = "INSERT INTO `lote_container` (`name`) VALUES ('$lote_container')";
            $this->db->query($sql);

            // Pegando o ID do container após a criação
            $containerID = $this->db->get_con()->insert_id;
        } else {
            $row = $result->fetch_assoc();
            $containerID = $row["ID"];

            $sql = "SELECT * FROM `products_in_container` WHERE 
                        `container_ID` = $containerID AND `product_ID` = $product_ID";
            $result = $this->db->query($sql);

            if ($result->num_rows != 0) {
                throw new Exception("O produto já está no container.");
            }
        }

        // Criando registro após a criação do container
        $this->db->query("INSERT INTO `products_in_container` (`container_ID`, `product_ID`, `quantity`, `quantity_expected`,  `to_stock`, `arrival_date`) 
                    VALUES (
                        $containerID,
                        $product_ID,
                        $quantidade,
                        $quantidade,
                        $to_stock,
                        NOW()
                    )");

        Lancamento::registrarEntrada($this->db, $product_ID, $to_stock, $quantidade, $observacao);
    }

    public static function registrarEntrada($db, $product_ID, $stock_ID, $quantity, $observation = null)
    {
        $result = $db->query(
            "SELECT `ID` FROM `quantity_in_stock` 
                WHERE `product_ID` = $product_ID AND `stock_ID` = $stock_ID"
        );

        if ($result->num_rows == 0) {
            $db->query("INSERT INTO quantity_in_stock (`product_ID`, `stock_ID`) VALUES ($product_ID, $stock_ID)");
            $result = $db->query(
                "SELECT `ID` FROM `quantity_in_stock` 
                    WHERE `product_ID` = $product_ID AND `stock_ID` = $stock_ID"
            );
        }

        $row = $result->fetch_assoc();

        $db->query(
            "UPDATE `quantity_in_stock` 
                SET `quantity` = `quantity` + $quantity 
                WHERE `ID` = " . $row["ID"]
        );

        self::createTransaction(
            $db,
            $product_ID,
            null,
            $stock_ID,
            "Entrada",
            $quantity,
            observation: $observation
        );
    }



    public function criarEntradaEmMassa(
        $products
    ) {
        $this->db->beginTransaction(); // Inicia a transação

        try {
            foreach ($products as $product) {
                $product_ID = $product['product_ID'];
                $quantity = $product['quantity'];
                $lote_container = $product['lote_container'];
                $observation = $product['observation'];
                $stock_ID = 1; // Fixado no galpão

                // Verificando se o lote container já existe no banco de dados
                $sql = "SELECT `ID` FROM `lote_container` WHERE `name` = '$lote_container'";
                $result = $this->db->query($sql);

                // Se ele não existir, crie-o
                if ($result->num_rows == 0) {
                    $sql = "INSERT INTO `lote_container` (`name`) VALUES ('$lote_container')";
                    $this->db->query($sql);

                    // Pegando o ID do container após a criação
                    $containerID = $this->db->get_con()->insert_id;
                } else {
                    $row = $result->fetch_assoc();
                    $containerID = $row["ID"];

                    $sql = "SELECT * FROM `products_in_container` WHERE 
                            `container_ID` = $containerID AND `product_ID` = $product_ID";
                    $result = $this->db->query($sql);

                    if ($result->num_rows != 0) {
                        throw new Exception("O produto já está no container.");
                    }
                }

                // Criando registro após a criação do container
                $sql = "INSERT INTO `products_in_container` (`container_ID`, `product_ID`, `quantity`, `quantity_expected`, `arrival_date`) 
                        VALUES ($containerID, $product_ID, $quantity, $quantity, NOW())";
                $this->db->query($sql);

                self::registrarEntrada($this->db, $product_ID, $stock_ID, $quantity, $observation);
            }

            $this->db->commit(); // Confirma a transação
        } catch (Exception $e) {
            $this->db->rollback(); // Reverte a transação em caso de erro
            throw $e;
        }
    }

    public function criarReserva(
        $product_ID,
        $stock_ID,
        $quantity,
        $client_name,
        $rescue_date,
        $observation
    ) {
        $client_name = $this->db->escapeString($client_name);
        // Verificar se tem quantidade suficiente do produto para reservar
        $results = $this->db->query("SELECT * FROM quantity_in_stock WHERE 
            stock_ID = $stock_ID 
            AND product_ID = $product_ID 
            AND quantity >= $quantity");

        if ($results->num_rows > 0) {
            //cria registro na tabela reserva e altera quantidade na tabela stock
            $sql = "INSERT into `reserves` (product_ID, stock_ID, quantity, client_name, rescue_date) VALUES ($product_ID,
                $stock_ID,
                $quantity,
                '$client_name',
                '$rescue_date')";

            $this->db->query($sql);

            $this->db->query("UPDATE quantity_in_stock 
                SET quantity_in_reserve = quantity_in_reserve + $quantity, quantity = quantity - $quantity 
                WHERE stock_ID = $stock_ID AND product_ID = $product_ID");

            // $this->createTransaction($product_ID, $stock_ID, null, "Reserva", $quantity, $observation);
        } else {
            throw new Exception("O produto não possuí quantidade suficiente para reserva em estoque!");
        }
    }

    public function getAllReserves(int $page = 1, int $limit = 50, $where = 1)
    {
        if ($page <= 0) {
            $page = 1;
        }

        if ($limit > $this->MAX_LIMIT) {
            $limit = $this->MAX_LIMIT;
        }

        $offset = ($page - 1) * $limit;
        $sql = "SELECT 
                r.*,
                p.code AS code,
                s.name AS origin_container
            FROM 
                reserves AS r
            INNER JOIN 
                products AS p ON r.product_ID = p.ID
            INNER JOIN 
                stocks AS s ON r.stock_ID = s.ID
            WHERE 
                $where
            ORDER BY 
                r.created_at DESC 
            LIMIT 
                $limit OFFSET $offset";

        $reserves = $this->db->query($sql);

        $pageCountSql = "SELECT COUNT(*) AS count 
            FROM reserves r
            INNER JOIN products p ON r.product_ID = p.ID
         WHERE $where";
        $pageCount = $this->db->query($pageCountSql)->fetch_assoc()['count'];
        $pageCount = ceil($pageCount / $limit);

        return [
            "reserves" => $reserves,
            "pageCount" => $pageCount
        ];
    }

    public function reserveStock(int $id)
    {
        $result = $this->db->query("SELECT stock_ID FROM reserves WHERE ID = $id AND confirmed = 0");
        return $result->fetch_assoc()['stock_ID'] ?? null;
    }

    public function deleteReserve($id)
    {
        $results = $this->db->query("SELECT * FROM `reserves` WHERE `ID` = $id AND `confirmed` = 0");

        if ($results->num_rows > 0) {
            $reserve = $results->fetch_assoc();

            $quantity = $reserve['quantity'];
            $stock_ID = $reserve['stock_ID'];
            $product_ID = $reserve['product_ID'];

            $this->db->query("UPDATE quantity_in_stock 
            SET quantity_in_reserve = quantity_in_reserve - $quantity, quantity = quantity + $quantity 
            WHERE stock_ID = $stock_ID AND product_ID = $product_ID");

            $sql = "DELETE FROM `reserves` WHERE `ID` = $id";

            return $this->db->query($sql);
        }

        return false;
    }

    public function confirmReserve($id)
    {
        $results = $this->db->query("SELECT * FROM `reserves` WHERE `ID` = $id AND `confirmed` = 0");

        if ($results->num_rows > 0) {
            $reserve = $results->fetch_assoc();

            $quantity = $reserve['quantity'];
            $stock_ID = $reserve['stock_ID'];
            $product_ID = $reserve['product_ID'];

            $this->criarSaidaDaReserva(
                $product_ID,
                $quantity,
                $stock_ID,
                $reserve['client_name'],
                $reserve['observation']
            );

            $this->db->query("UPDATE `reserves` SET `confirmed` = 1 WHERE `ID` = $id");
            return true;
        }

        return false;
    }

    public function criarReservaEmMassa(
        $products
    ) {
        $this->db->beginTransaction(); // Inicia a transação

        try {
            foreach ($products as $product) {
                $product_ID = $product['product_ID'];
                $stock_ID = $product['stock'];
                $quantity = $product['quantity'];
                $client_name = $product['client'];
                $rescue_date = $product['rescue_date'];
                $observation = $product['observation'];

                // Verificar se tem quantidade suficiente do produto para reservar
                $results = $this->db->query("SELECT * FROM quantity_in_stock WHERE 
                    stock_ID = $stock_ID 
                    AND product_ID = $product_ID 
                    AND quantity >= $quantity");

                if ($results->num_rows > 0) {
                    //cria registro na tabela reserva e altera quantidade na tabela stock
                    $sql = "INSERT into `reserves` (product_ID, stock_ID, quantity, client_name, rescue_date) VALUES ($product_ID,
                        $stock_ID,
                        $quantity,
                        '$client_name',
                        '$rescue_date')";

                    $this->db->query($sql);

                    $this->db->query("UPDATE quantity_in_stock 
                        SET quantity_in_reserve = quantity_in_reserve + $quantity, quantity = quantity - $quantity 
                        WHERE stock_ID = $stock_ID AND product_ID = $product_ID");

                    // $this->createTransaction($product_ID, $stock_ID, null, "Reserva", $quantity, $observation);
                } else {
                    throw new Exception("O produto não possuí quantidade suficiente para reserva em estoque!");
                }
            }

            $this->db->commit();
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }
    public function criarSaidaDaReserva(
        $product_ID,
        $quantidade,
        $stock_ID,
        $nome_cliente,
        $observacao
    ) {
        if (!$this->canOperate($product_ID, "Saída", $quantidade)) {
            throw new Exception("Essa operação já foi realizada. Aguarde alguns segundos e recarregue a página");
        }

        // $this->db->beginTransaction(); // Inicia a transação
        $result = $this->db->query(
            "SELECT * FROM `quantity_in_stock` 
            WHERE `product_ID` = $product_ID AND `stock_ID` = $stock_ID"
        );

        if ($result->num_rows == 0) {
            throw new Exception("Quantidade insuficiente do produto no estoque selecionado");
        }

        $row = $result->fetch_assoc();
        if ($row["quantity_in_reserve"] < (int) $quantidade) {
            throw new Exception("Quantidade insuficiente do produto no estoque selecionado");
        }

        // Alterando quantidade do produto no estoque
        $this->db->query(
            "UPDATE `quantity_in_stock` 
            SET `quantity_in_reserve` = `quantity_in_reserve` - $quantidade 
            WHERE `ID` = " . $row["ID"]
        );

        // Criando Transação do tipo Saída para esse produto e estoque
        self::createTransaction($this->db, $product_ID, $stock_ID, null, "Saída", $quantidade, $nome_cliente, $observacao);
    }

    public function criarSaida(
        $product_ID,
        $quantidade,
        $stock_ID,
        $nome_cliente,
        $observacao
    ) {
        if (!$this->canOperate($product_ID, "Saída", $quantidade)) {
            throw new Exception("Essa operação já foi realizada. Aguarde alguns segundos e recarregue a página");
        }

        // $this->db->beginTransaction(); // Inicia a transação
        $result = $this->db->query(
            "SELECT * FROM `quantity_in_stock` 
            WHERE `product_ID` = $product_ID AND `stock_ID` = $stock_ID"
        );

        if ($result->num_rows == 0) {
            throw new Exception("Quantidade insuficiente do produto no estoque selecionado");
        }

        $row = $result->fetch_assoc();
        if ($row["quantity"] < (int) $quantidade) {
            throw new Exception("Quantidade insuficiente do produto no estoque selecionado");
        }

        // Alterando quantidade do produto no estoque
        $this->db->query(
            "UPDATE `quantity_in_stock` 
            SET `quantity` = `quantity` - $quantidade 
            WHERE `ID` = " . $row["ID"]
        );

        // Criando Transação do tipo Saída para esse produto e estoque
        self::createTransaction($this->db, $product_ID, $stock_ID, null, "Saída", $quantidade, $nome_cliente, $observacao);
    }

    public function criarSaidaEmMassa(
        $products
    ) {
        $this->db->beginTransaction(); // Inicia a transação

        try {
            foreach ($products as $product) {
                $product_ID = $product['product_ID'];
                $quantidade = $product['quantity'];
                $stock_ID = $product['stock'];
                $nome_cliente = $product['client'];
                $observacao = $product['observation'];

                $result = $this->db->query(
                    "SELECT * FROM `quantity_in_stock` 
                    WHERE `product_ID` = $product_ID AND `stock_ID` = $stock_ID"
                );

                if ($result->num_rows == 0) {
                    throw new Exception("Quantidade insuficiente do produto no estoque selecionado");
                }

                $row = $result->fetch_assoc();
                if ($row["quantity"] < (int) $quantidade) {
                    throw new Exception("Quantidade insuficiente do produto no estoque selecionado");
                }

                // Alterando quantidade do produto no estoque
                $this->db->query(
                    "UPDATE `quantity_in_stock` 
                    SET `quantity` = `quantity` - $quantidade 
                    WHERE `ID` = " . $row["ID"]
                );

                // Criando Transação do tipo Saída para esse produto e estoque
                self::createTransaction($this->db, $product_ID, $stock_ID, null, "Saída", $quantidade, $nome_cliente, $observacao);
            }

            $this->db->commit(); // Confirma a transação
        } catch (Exception $e) {
            $this->db->rollback(); // Reverte a transação em caso de erro
            throw $e; // Lança a exceção para cima
        }
    }

    public function criarTransferencia(
        $product_ID,
        $quantidade,
        $estoque_origem_ID,
        $estoque_destino_ID,
        $localizacao,
        $observacao
    ) {
        $localizacao = $this->db->escapeString($localizacao);
        $observacao = $this->db->escapeString($observacao);
        $this->db->query("INSERT INTO `transferences` (`product_ID`, `quantity`, `from_stock_ID`, `to_stock_ID`, `location`, `observation`) 
            VALUES ($product_ID, $quantidade, $estoque_origem_ID, $estoque_destino_ID, '$localizacao', '$observacao')");
    }

    public function criarTransferenciaEmMassa(
        $products
    ) {
        foreach ($products as $product) {
            $product_ID = $product['product_ID'];
            $quantity = $product['quantity'];
            $from_stock_ID = $product['from_stock'];
            $to_stock_ID = $product['to_stock'];
            $location = $this->db->escapeString($product['location']);
            $observation = $this->db->escapeString($product['observation']);

            $query = "INSERT INTO `transferences` (`product_ID`, `quantity`, `from_stock_ID`, `to_stock_ID`, `location`, `observation`) 
            VALUES ($product_ID, $quantity, $from_stock_ID, $to_stock_ID, '$location', '$observation')";

            $this->db->query($query);
        }
    }

    public function confirmarTransferencias($transference_IDs)
    {
        $this->db->beginTransaction();
        try {
            $transference_IDs_str = implode(",", array_map(function ($transference) {
                return $transference->id;
            }, $transference_IDs));

            $result = $this->db->query("SELECT `transferences`.*, `products`.`code`, `from_stock`.`name` as `from_stock_name` FROM `transferences` 
            INNER JOIN `products` ON `transferences`.`product_ID` = `products`.`ID`
            LEFT JOIN `stocks` AS `from_stock` ON `transferences`.`from_stock_ID` = `from_stock`.`ID`
            WHERE `transferences`.`ID` IN ($transference_IDs_str)");

            if ($result->num_rows != count($transference_IDs)) {
                throw new Exception("Algum dos IDs de transferência não é válido");
            }

            while ($transference = $result->fetch_assoc()) {
                $product_code = $transference["code"];
                $product_ID = $transference["product_ID"];
                $quantity = $transference_IDs[array_search($transference["ID"], array_column($transference_IDs, 'id'))]->quantity;
                $from_stock_ID = $transference["from_stock_ID"];
                $to_stock_ID = $transference["to_stock_ID"];
                $from_stock_name = $transference["from_stock_name"];
                $observation = $transference["observation"];

                $quantityCheckResult = $this->db->query("SELECT * FROM `quantity_in_stock` WHERE `product_ID` = $product_ID AND `stock_ID` = $from_stock_ID");
                $row = $quantityCheckResult->fetch_assoc();

                if ($row == null || $row["quantity"] < (int) $quantity) {
                    throw new Exception("Quantidade insuficiente do produto de ID '$product_ID' e Código '$product_code' no estoque '$from_stock_name'");
                }

                $estoque_origem_quantidade_ID = $row["ID"];

                // Verificar se produto já tem registro no estoque destino
                $destStockCheckResult = $this->db->query("SELECT `ID`, `quantity` FROM `quantity_in_stock` WHERE `product_ID` = $product_ID AND `stock_ID` = $to_stock_ID");

                if ($destStockCheckResult->num_rows == 0) {
                    $this->db->query("INSERT INTO quantity_in_stock (`product_ID`, `stock_ID`, `quantity`) VALUES ($product_ID, $to_stock_ID, $quantity)");
                } else {
                    $row = $destStockCheckResult->fetch_assoc();
                    $estoque_destino_quantidade_ID = $row["ID"];
                    $nova_quantidade = $row["quantity"] + $quantity;
                    $this->db->query("UPDATE `quantity_in_stock` SET `quantity` = $nova_quantidade WHERE `ID` = $estoque_destino_quantidade_ID");
                }

                // Alterando quantidade do produto no estoque origem
                $this->db->query("UPDATE `quantity_in_stock` SET `quantity` = `quantity` - $quantity WHERE `ID` = $estoque_origem_quantidade_ID");

                self::createTransaction($this->db, $product_ID, $from_stock_ID, $to_stock_ID, "Transferência", $quantity, null, $observation);
                $this->db->query("UPDATE `transferences` SET `confirmed` = 1 WHERE `ID` = " . $transference["ID"]);
            }

            $this->db->commit(); // Confirma a transação
        } catch (Exception $e) {
            $this->db->rollback(); // Reverte a transação em caso de erro
            throw $e; // Lança a exceção para cima
        }
    }


    public function cancelarTransferencias($transference_IDs)
    {
        $transference_IDs_str = implode(",", $transference_IDs);

        $result = $this->db->query("SELECT * FROM `transferences` WHERE `ID` IN ($transference_IDs_str)");

        if ($result->num_rows != count($transference_IDs)) {
            throw new Exception("Algum dos IDs de transferência não é válido");
        }

        // Cancelar cada transferencia - remover da tabela
        $this->db->query("DELETE FROM `transferences` WHERE `ID` IN ($transference_IDs_str)");
    }

    public function getTransferenciasPendentes($where = "1")
    {
        $query = "SELECT `transferences`.*, `products`.`code`, `products`.`importer`, `products`.`description`, `from_stock`.`name` as `from_stock_name`, `to_stock`.`name` as `to_stock_name` FROM `transferences` 
        INNER JOIN `products` ON `transferences`.`product_ID` = `products`.`ID`
        LEFT JOIN `stocks` AS `from_stock` ON `transferences`.`from_stock_ID` = `from_stock`.`ID`
        LEFT JOIN `stocks` AS `to_stock` ON `transferences`.`to_stock_ID` = `to_stock`.`ID`
        WHERE `confirmed` = 0 AND $where";
        $result = $this->db->query($query);

        $transferences = [];
        while ($row = $result->fetch_assoc()) {
            $transferences[] = $row;
        }

        return $transferences;
    }

    public function criarDevolucao(
        $produto_ID,
        $quantidade,
        $estoque_destino_ID,
        $cliente,
        $observacao
    ) {
        if (!$this->canOperate($produto_ID, "Devolução", $quantidade)) {
            throw new Exception("Essa operação já foi realizada. Aguarde alguns segundos e recarregue a página");
        }

        // $this->db->beginTransaction(); // Inicia a transação
        $result = $this->db->query(
            "SELECT * FROM `quantity_in_stock` 
            WHERE `product_ID` = $produto_ID AND `stock_ID` = $estoque_destino_ID"
        );

        // Se não existir, criar registro
        if ($result->num_rows == 0) {
            $this->db->query("INSERT INTO quantity_in_stock (`product_ID`, `stock_ID`, `quantity`) VALUES ($produto_ID, $estoque_destino_ID, $quantidade)");
        } else {
            // Se existir, atualizar a quantidade
            $row = $result->fetch_assoc();
            $estoque_destino_quantidade_ID = $row["ID"];
            $nova_quantidade = $row["quantity"] + $quantidade;
            $this->db->query(
                "UPDATE `quantity_in_stock` 
            SET `quantity` = $nova_quantidade
            WHERE `ID` = $estoque_destino_quantidade_ID"
            );
        }

        self::createTransaction($this->db, $produto_ID, null, $estoque_destino_ID, "Devolução", $quantidade, $cliente, $observacao);
    }

    public function criarDevolucaoEmMassa(
        $products
    ) {
        $this->db->beginTransaction();

        try {
            foreach ($products as $product) {
                $product_ID = $product['product_ID'];
                $quantity = $product['quantity'];
                $stock_ID = $product['stock'];
                $client = $product['client'];
                $observation = $product['observation'];

                $result = $this->db->query(
                    "SELECT * FROM `quantity_in_stock` 
                    WHERE `product_ID` = $product_ID AND `stock_ID` = $stock_ID"
                );

                // Se não existir, criar registro
                if ($result->num_rows == 0) {
                    $this->db->query("INSERT INTO quantity_in_stock (`product_ID`, `stock_ID`, `quantity`) VALUES ($product_ID, $stock_ID, $quantity)");
                } else {
                    // Se existir, atualizar a quantidade
                    $row = $result->fetch_assoc();
                    $estoque_destino_quantidade_ID = $row["ID"];
                    $nova_quantidade = $row["quantity"] + $quantity;
                    $this->db->query(
                        "UPDATE `quantity_in_stock` 
                    SET `quantity` = $nova_quantidade
                    WHERE `ID` = $estoque_destino_quantidade_ID"
                    );
                }

                self::createTransaction($this->db, $product_ID, null, $stock_ID, "Devolução", $quantity, $client, $observation);
            }

            $this->db->commit();
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    private function canOperate($product_ID, $type_ID, $quantity, $delay_time = 20)
    {
        $transaction_type_ID = self::getTransactionTypeID($this->db, $type_ID);

        $sql = "SELECT COUNT(*) AS quantity 
            FROM `transactions` 
            WHERE `product_ID` = ? 
              AND `type_ID` = ? 
              AND `quantity` = ? 
              AND TIMESTAMPDIFF(SECOND, `created_at`, NOW()) < ?";

        if ($stmt = $this->db->prepare($sql)) {
            $stmt->bind_param("iiid", $product_ID, $transaction_type_ID, $quantity, $delay_time);
            $stmt->execute();
            $result = $stmt->get_result();
            $quantityCount = (int) $result->fetch_assoc()['quantity'];

            return !($quantityCount > 0);
        } else {
            // Handle errors
            return false;
        }
    }

    private static function createTransaction($db, $product_ID, $from_stock_ID, $to_stock_ID, $type_ID, $quantity, $client_name = null, $observation = null)
    {
        $user = AuthManager::getUser();

        if (!$user) {
            throw new Exception("Usuário não encontrado para que a tarnsação seja realizada", 1);
        }

        $operator_ID = $user["id"];

        if ($from_stock_ID) {
            self::getLastEntriesAndQuantity($db, $product_ID, $from_stock_ID);
        }
        if ($to_stock_ID) {
            self::getLastEntriesAndQuantity($db, $product_ID, $to_stock_ID);
        }

        // Check if the transaction type exists, if not, create it
        $transaction_type_ID = self::getTransactionTypeID($db, $type_ID);

        $from_stock = $from_stock_ID !== null ? $from_stock_ID : 'NULL';
        $to_stock = $to_stock_ID !== null ? $to_stock_ID : 'NULL';

        if (!$observation || empty($observation)) {
            $observation = "null";
        } else {
            $observation = '"' . $db->escapeString("$observation") . '"';
        }

        if ($client_name && !empty($client_name)) {
            $client_name = '"' . $db->escapeString($client_name) . '"';
        } else {
            $client_name = "null";
        }

        $sql = "INSERT INTO `transactions_history` 
            (
                `product_ID`, 
                `from_stock_ID`, 
                `to_stock_ID`, 
                `type_ID`, 
                `quantity`, 
                `client_name`, 
                `operator_ID`, 
                `observation`
            ) 
            VALUES 
            (
                $product_ID, 
                $from_stock, 
                $to_stock, 
                $transaction_type_ID, 
                $quantity, 
                $client_name,
                $operator_ID,
                $observation
            )";


        $db->query($sql);

        // Insert the transaction
        $sql = "INSERT INTO `transactions` 
            (
                `product_ID`, 
                `from_stock_ID`, 
                `to_stock_ID`, 
                `type_ID`, 
                `quantity`, 
                `client_name`, 
                `operator_ID`, 
                `observation`
            ) 
            VALUES 
            (
                $product_ID, 
                $from_stock, 
                $to_stock, 
                $transaction_type_ID, 
                $quantity, 
                $client_name,
                $operator_ID,
                $observation
            )";

        return $db->query($sql);
    }

    private static function getTransactionTypeID($db, $transaction_type)
    {
        $transaction_type = $db->escapeString($transaction_type);
        $result = $db->query("SELECT `ID` FROM `transaction_types` WHERE `type` = '$transaction_type'");

        if ($result->num_rows > 0) {
            return $result->fetch_assoc()["ID"];
        } else {
            // If the transaction type does not exist, create it
            $db->query("INSERT INTO `transaction_types` (`type`) VALUES ('$transaction_type')");
            return $db->get_con()->insert_id;
        }
    }

    private static function getLastEntriesAndQuantity($db, $product_ID, $stock_ID = 1)
    {
        // Obter o saldo necessário
        $stmt = $db->prepare(
            "SELECT `ID`, (quantity + quantity_in_reserve) as saldo 
            FROM `quantity_in_stock` 
            WHERE `product_ID` = ? AND `stock_ID` = ?"
        );
        $stmt->bind_param("ii", $product_ID, $stock_ID);
        $stmt->execute();
        $stock_result = $stmt->get_result()->fetch_assoc();

        // Verificar se o registro foi encontrado
        if (!$stock_result) {
            throw new Exception("Registro de estoque não encontrado em Lancamento::getLastEntriesAndQuantity.");
        }

        $quantity_in_stock_ID = $stock_result["ID"];
        $required_quantity = $stock_result["saldo"];
        $entries = [];
        $quantity_sum = 0;

        // Consultar entradas para o estoque 1
        if ($stock_ID == 1) {
            $query = "SELECT ID, quantity 
            FROM products_in_container 
            WHERE product_ID = ? AND in_stock = 1 
            ORDER BY updated_at DESC";

            $stmt = $db->prepare($query);
            $stmt->bind_param("i", $product_ID);
            $stmt->execute();
            $result = $stmt->get_result();

            while ($row = $result->fetch_assoc()) {
                $entries[] = $row['ID'];
                $quantity_sum += $row['quantity'];

                if ($quantity_sum >= $required_quantity)
                    break;
            }
        }
        // Consultar entradas para o estoque 2
        else if ($stock_ID == 2) {
            $query = "SELECT ID, quantity 
            FROM `transactions` 
            WHERE product_ID = ? AND to_stock_ID = 2 AND type_ID = 3
            ORDER BY created_at";

            $stmt = $db->prepare($query);
            $stmt->bind_param("i", $product_ID);
            $stmt->execute();
            $result = $stmt->get_result();

            while ($row = $result->fetch_assoc()) {
                $entries[] = $row['ID'];
                $quantity_sum += $row['quantity'];

                if ($quantity_sum >= $required_quantity)
                    break;
            }
        }

        $last_entries = implode(",", $entries); // IDs das últimas entradas

        // Atualizar a tabela quantity_in_stock
        $stmt = $db->prepare(
            "UPDATE quantity_in_stock
        SET last_entries = ?, entry_quantity = ?
        WHERE ID = ?"
        );
        $stmt->bind_param("sii", $last_entries, $quantity_sum, $quantity_in_stock_ID);
        $stmt->execute();
    }
}
