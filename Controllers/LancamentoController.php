<?php
require_once "Models/Lancamento.php";
require_once "Models/Estoque.php";
require_once "Controllers/_Controller.php";
require_once "Utils/PhpExporter.php";

class LancamentoController extends _Controller
{
    public $lancamentoModel;
    public $estoqueModel;

    public function __construct()
    {
        parent::__construct("Lancamento");

        $this->verifyReadPermission();
        $this->lancamentoModel = new Lancamento();
        $this->estoqueModel = new Estoque();
    }

    public function index()
    {
        $this->entrada();
    }

    public function entrada()
    {
        // Verifica se há uma mensagem de erro na sessão
        $mensagem_erro = isset($_SESSION['mensagem_erro']) ? $_SESSION['mensagem_erro'] : "";
        unset($_SESSION['mensagem_erro']); // Remove a mensagem de erro da sessão

        // Verifica se há uma variável de sucesso na sessão
        $sucesso = isset($_SESSION['sucesso']) ? $_SESSION['sucesso'] : false;
        unset($_SESSION['sucesso']); // Remove a variável de sucesso da sessão

        if ($_SERVER["REQUEST_METHOD"] == "POST") {
            $this->verifyWritePermission();

            $produto_id = $this->requireId($_POST["produto_id"] ?? null);
            $quantidade = $this->requireId($_POST["quantidade"] ?? null);
            $lote_container = $_POST["lote_container"];
            $to_stock  =  $this->requireStock($_POST["to_stock"] ?? null);
            $observacao = $_POST["observacao"];

            try {
                $this->lancamentoModel->criarEntrada(
                    $produto_id,
                    $quantidade,
                    $lote_container,
                    $to_stock,
                    $observacao
                );
                $_SESSION['sucesso'] = true; // Define a variável de sucesso na sessão
                header("Location: " . $_SERVER["REQUEST_URI"]);
                exit();
            } catch (Exception $e) {
                $_SESSION['mensagem_erro'] = $e->getMessage(); // Define a mensagem de erro na sessão
                header("Location: " . $_SERVER["REQUEST_URI"]);
                exit();
            }
        }

        require_once "Views/Lancamento/Entrada.php";
    }

    public function saida()
    {
        // Verifica se há uma mensagem de erro na sessão
        $mensagem_erro = isset($_SESSION['mensagem_erro']) ? $_SESSION['mensagem_erro'] : "";
        unset($_SESSION['mensagem_erro']); // Remove a mensagem de erro da sessão

        // Verifica se há uma variável de sucesso na sessão
        $sucesso = isset($_SESSION['sucesso']) ? $_SESSION['sucesso'] : false;
        unset($_SESSION['sucesso']); // Remove a variável de sucesso da sessão

        if ($_SERVER["REQUEST_METHOD"] == "POST") {
            $this->verifyWritePermission();

            $produto_ID = $this->requireId($_POST["produto_id"] ?? null);
            $quantidade = $this->requireId($_POST["quantidade"] ?? null);
            $stock_ID = $this->requireStock($_POST["estoque_origem"] ?? null);
            $cliente = $_POST["cliente"];
            $observacao = $_POST["observacao"];

            try {
                $this->lancamentoModel->criarSaida(
                    $produto_ID,
                    $quantidade,
                    $stock_ID,
                    $cliente,
                    $observacao
                );
                $_SESSION['sucesso'] = true; // Define a variável de sucesso na sessão
                header("Location: " . $_SERVER["REQUEST_URI"]);
                exit();
            } catch (Exception $e) {
                $_SESSION['mensagem_erro'] = $e->getMessage(); // Define a mensagem de erro na sessão
                header("Location: " . $_SERVER["REQUEST_URI"]);
                exit();
            }
        }

        $stocks = $this->estoqueModel->getAll($this->userPermissionManager->stockIds());
        require_once "Views/Lancamento/Saida.php";
    }

    public function transferencia()
    {
        // Verifica se há uma mensagem de erro na sessão
        $mensagem_erro = isset($_SESSION['mensagem_erro']) ? $_SESSION['mensagem_erro'] : "";
        unset($_SESSION['mensagem_erro']); // Remove a mensagem de erro da sessão

        // Verifica se há uma variável de sucesso na sessão
        $sucesso = isset($_SESSION['sucesso']) ? $_SESSION['sucesso'] : false;
        unset($_SESSION['sucesso']); // Remove a variável de sucesso da sessão

        if ($_SERVER["REQUEST_METHOD"] == "POST") {
            $this->verifyWritePermission();

            $produto_ID = $this->requireId($_POST["produto_id"] ?? null);
            $quantidade = $this->requireId($_POST["quantidade"] ?? null);
            $estoque_origem = $this->requireStock($_POST["estoque_origem"] ?? null);
            $estoque_destino = $this->requireStock($_POST["estoque_destino"] ?? null);
            $localizacao = $_POST["localizacao"];
            $observacao = $_POST["observacao"];

            try {
                $this->lancamentoModel->criarTransferencia(
                    $produto_ID,
                    $quantidade,
                    $estoque_origem,
                    $estoque_destino,
                    $localizacao,
                    $observacao
                );
                $_SESSION['sucesso'] = true; // Define a variável de sucesso na sessão
                header("Location: " . $_SERVER["REQUEST_URI"]);
                exit();
            } catch (Exception $e) {
                $_SESSION['mensagem_erro'] = $e->getMessage(); // Define a mensagem de erro na sessão
                header("Location: " . $_SERVER["REQUEST_URI"]);
                exit();
            }
        }

        $stocks = $this->estoqueModel->getAll($this->userPermissionManager->stockIds());
        require_once "Views/Lancamento/Transferencia.php";
    }

    public function devolucao()
    {
        // Verifica se há uma mensagem de erro na sessão
        $mensagem_erro = isset($_SESSION['mensagem_erro']) ? $_SESSION['mensagem_erro'] : "";
        unset($_SESSION['mensagem_erro']); // Remove a mensagem de erro da sessão

        // Verifica se há uma variável de sucesso na sessão
        $sucesso = isset($_SESSION['sucesso']) ? $_SESSION['sucesso'] : false;
        unset($_SESSION['sucesso']); // Remove a variável de sucesso da sessão

        if ($_SERVER["REQUEST_METHOD"] == "POST") {
            $this->verifyWritePermission();

            $produto_ID = $this->requireId($_POST["produto_id"] ?? null);
            $quantidade = $this->requireId($_POST["quantidade"] ?? null);
            $estoque_destino = $this->requireStock($_POST["estoque_destino"] ?? null);
            $cliente = $_POST["cliente"];
            $observacao = $_POST["observacao"];

            try {
                $this->lancamentoModel->criarDevolucao(
                    $produto_ID,
                    $quantidade,
                    $estoque_destino,
                    $cliente,
                    $observacao
                );
                $_SESSION['sucesso'] = true; // Define a variável de sucesso na sessão
                header("Location: " . $_SERVER["REQUEST_URI"]);
                exit();
            } catch (Exception $e) {
                $_SESSION['mensagem_erro'] = $e->getMessage(); // Define a mensagem de erro na sessão
                header("Location: " . $_SERVER["REQUEST_URI"]);
                exit();
            }
        }

        $stocks = $this->estoqueModel->getAll($this->userPermissionManager->stockIds());
        require_once "Views/Lancamento/Devolucao.php";
    }

    public function reserva()
    {
        // Verifica se há uma mensagem de erro na sessão
        $mensagem_erro = isset($_SESSION['mensagem_erro']) ? $_SESSION['mensagem_erro'] : "";
        unset($_SESSION['mensagem_erro']); // Remove a mensagem de erro da sessão

        // Verifica se há uma variável de sucesso na sessão
        $sucesso = isset($_SESSION['sucesso']) ? $_SESSION['sucesso'] : false;
        unset($_SESSION['sucesso']); // Remove a variável de sucesso da sessão

        if ($_SERVER["REQUEST_METHOD"] == "POST") {
            $this->verifyWritePermission();

            $product_ID = $this->requireId($_POST["produto_id"] ?? null);
            $quantity = $this->requireId($_POST["quantidade"] ?? null);
            $stock_ID = $this->requireStock($_POST["estoque_origem"] ?? null);
            $client_name = $_POST["cliente"];
            $observation = $_POST["observacao"];
            $dataRetirada = new DateTime($_POST['dataRetirada']);
            $dataRetiradaFormatada = $dataRetirada->format('Y-m-d H:i:s');

            try {
                $this->lancamentoModel->criarReserva(
                    $product_ID,
                    $stock_ID,
                    $quantity,
                    $client_name,
                    $dataRetiradaFormatada,
                    $observation
                );
                $_SESSION['sucesso'] = true; // Define a variável de sucesso na sessão
                header("Location: " . $_SERVER["REQUEST_URI"]);
                exit();
            } catch (Exception $e) {
                $_SESSION['mensagem_erro'] = $e->getMessage(); // Define a mensagem de erro na sessão
                header("Location: " . $_SERVER["REQUEST_URI"]);
                exit();
            }
        }

        $stocks = $this->estoqueModel->getAll($this->userPermissionManager->stockIds());
        require_once "Views/Lancamento/Reserva.php";
    }

    private function transferIds($ids)
    {
        if (!is_array($ids) || !$ids) {
            $this->deny();
        }
        $ids = array_map([$this, 'requireId'], $ids);
        $filter = $this->userPermissionManager->movementFilter("transferences");
        $rows = $this->lancamentoModel->getTransferenciasPendentes(
            "transferences.ID IN (" . implode(',', $ids) . ") AND $filter"
        );
        if (count($rows) !== count($ids)) {
            $this->deny();
        }
        return $ids;
    }

    public function exportarTransferencias()
    {
        if ($_SERVER["REQUEST_METHOD"] == "POST") {
            $transferenciasIds = json_decode($_POST["transference-ids"]);
            $idsString = implode(",", $this->transferIds($transferenciasIds));

            $transferencias = $this->lancamentoModel->getTransferenciasPendentes(
                "`transferences`.`ID` IN ($idsString)"
            );

            $this->exportTransferenciasExcel(
                $transferencias,
                "Transferências Data" . date('d-m-Y H:i:s')
            );
        }
    }

    public function conferirTransferencias()
    {
        // Verifica se há uma mensagem de erro na sessão
        $mensagem_erro = isset($_SESSION['mensagem_erro']) ? $_SESSION['mensagem_erro'] : "";
        unset($_SESSION['mensagem_erro']); // Remove a mensagem de erro da sessão

        // Verifica se há uma variável de sucesso na sessão
        $sucesso = isset($_SESSION['sucesso']) ? $_SESSION['sucesso'] : false;
        unset($_SESSION['sucesso']); // Remove a variável de sucesso da sessão

        $transferencias = $this->lancamentoModel->getTransferenciasPendentes($this->userPermissionManager->movementFilter("transferences"));
        $this->view('Lancamento/ConferirTransferencias', [
            'transferencias' => $transferencias,
            'mensagem_erro' => $mensagem_erro,
            'sucesso' => $sucesso
        ]);
    }

    public function exportarConferirTransferencias()
    {
        if ($_SERVER["REQUEST_METHOD"] == "POST") {
            $transferenciasIds = json_decode($_POST["transference-ids"]);
            $idsString = implode(",", $this->transferIds($transferenciasIds));

            $transferencias = $this->lancamentoModel->getTransferenciasPendentes(
                "`transferences`.`ID` IN ($idsString)"
            );

            $this->exportTransferenciasExcel(
                $transferencias,
                "Transferencias_a_conferir " . date('d-m-Y H\h i\m')
            );
        }
    }

    public function baixarTemplateTransferencia()
    {
        $stockOptions = $this->getStockOptions();

        PhpExporter::exportToExcel(
            ['EAN', 'Código', 'Importadora', 'Quantidade', 'Estoque Origem', 'Estoque Destino', 'Localização', 'Observação'],
            [],
            "template_transferencia",
            [
                ['column' => 5, 'options' => $stockOptions],
                ['column' => 6, 'options' => $stockOptions],
            ]
        );
    }

    private function getStockOptions()
    {
        return array_column(
            $this->estoqueModel->getAll($this->userPermissionManager->stockIds())->fetch_all(MYSQLI_ASSOC),
            'name'
        );
    }

    private function mapTransferenciasToExportRows($transferencias)
    {
        return array_map(function ($transferencia) {
            return [
                $transferencia['code'],
                $transferencia['importer'],
                $transferencia['description'],
                $transferencia['quantity'],
                $transferencia['from_stock_name'],
                $transferencia['to_stock_name'],
                $transferencia['observation']
            ];
        }, $transferencias);
    }

    private function exportTransferenciasExcel($transferencias, $fileName)
    {
        $stockOptions = $this->getStockOptions();

        PhpExporter::exportToExcel(
            ['Produto', 'Importadora', 'Descrição', 'Quantidade', 'Origem', 'Destino', 'Observação'],
            $this->mapTransferenciasToExportRows($transferencias),
            $fileName,
            [
                ['column' => 5, 'options' => $stockOptions],
                ['column' => 6, 'options' => $stockOptions],
            ]
        );
    }

    public function confirmarTransferencias()
    {
        if ($_SERVER["REQUEST_METHOD"] == "POST") {
            $this->verifyWritePermission();

            try {
                $transferencias = json_decode($_POST["transferences"]);
                if (!is_array($transferencias)) {
                    $this->deny();
                }
                $this->transferIds(array_column($transferencias, 'id'));
                foreach ($transferencias as $transferencia) {
                    $transferencia->id = $this->requireId($transferencia->id);
                    $transferencia->quantity = $this->requireId($transferencia->quantity ?? null);
                }
                $this->lancamentoModel->confirmarTransferencias($transferencias);
                $_SESSION['sucesso'] = true;
            } catch (Exception $e) {
                $_SESSION['mensagem_erro'] = $e->getMessage();
            }
        }

        header("Location: /lancamento/conferirTransferencias");
        exit();
    }

    public function cancelarTransferencias()
    {
        if ($_SERVER["REQUEST_METHOD"] == "POST") {
            try {
                $transferencias = json_decode($_POST["transference-ids"]);
                $this->verifyDeletePermission();
                $this->lancamentoModel->cancelarTransferencias($this->transferIds($transferencias));
                $_SESSION['sucesso'] = true;
                header("Location: /lancamento/conferirTransferencias");
                exit();
            } catch (Exception $e) {
                $_SESSION['mensagem_erro'] = $e->getMessage();
                header("Location: /lancamento/conferirTransferencias");
                exit();
            }
        }

        header("Location: /lancamento/conferirTransferencias");
    }
}
