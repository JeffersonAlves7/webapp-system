<?php
require_once "Models/Historico.php";
require_once "Models/Estoque.php";
require_once "Controllers/_Controller.php";
require_once "Utils/PhpExporter.php";

class HistoricoController extends _Controller
{
    public $historicoModel;

    public function __construct()
    {
        parent::__construct("Histórico");

        $this->verifyReadPermission();
        $this->historicoModel = new Historico();
    }

    public function index()
    {
        $this->transferencias();
    }

    public function entradas()
    {
        $transaction_type_ID = 1;

        $this->view(
            "Historico/Entradas",
            $this->renderTransactions($transaction_type_ID, "HistoricoEntradas")
        );
    }

    public function saidas()
    {
        $transaction_type_ID = 2;

        $this->view(
            "Historico/Saidas",
            $this->renderTransactions($transaction_type_ID, "HistoricoSaidas")
        );
    }

    public function transferencias()
    {
        $transaction_type_ID = 3;

        $this->view(
            "Historico/Transferencias",
            $this->renderTransactions($transaction_type_ID, "HistoricoTransferencias")
        );
    }

    public function devolucoes()
    {
        $transaction_type_ID = 4;


        $this->view(
            "Historico/Devolucoes",
            $this->renderTransactions($transaction_type_ID, "HistoricoDevolucoes")
        );
    }

    public function reservas()
    {
        $where = $this->userPermissionManager->stockFilter("reserves.stock_ID");

        if (isset($_GET["code"]) && !empty($_GET["code"])) {
            $code = $this->filterText($_GET["code"]);
            $where .= " AND `products`.`code` = '$code'";
        }

        if (isset($_GET["data-inicio"]) && !empty($_GET["data-inicio"])) {
            $dataInicio = $this->filterText($_GET["data-inicio"]);
            $where .= " AND `reserves`.`created_at` >= '$dataInicio'";
        }

        if (isset($_GET["data-fim"]) && !empty($_GET["data-fim"])) {
            $dataFim = $this->filterText($_GET["data-fim"]);
            $where .= " AND `reserves`.`created_at` <= '$dataFim'";
        }

        if (isset($_GET["action"]) && $_GET["action"] == "exportarReservas") {
            $reservas = $this->historicoModel->getReservas(1, 1000000, $where);
            PhpExporter::exportToExcel(
                ['Produto', 'Quantidade', 'Estoque', 'Data', 'Observação'],
                array_map(function ($reserva) {
                    return [
                        $reserva["code"],
                        $reserva["quantity"],
                        $reserva["stock_name"],
                        date("d/m/Y H:i", strtotime($reserva["created_at"])),
                        $reserva["observation"],
                    ];
                }, $reservas["reservations"]),
                "historicoReservas"
            );

            return;
        }

        $page = isset($_GET["page"]) && is_numeric($_GET["page"]) ? $_GET["page"] : 1;
        $limit = 50;

        $reservas = $this->historicoModel->getReservas($page, $limit, $where);

        $this->view("Historico/Reservas", ["reservas" => $reservas["reservations"], "pageCount" => $reservas["pageCount"]]);
    }

    private function renderTransactions($transaction_type_ID, $exportFileName = "historicoTransferencias")
    {
        $where = $this->userPermissionManager->movementFilter("transactions_history");

        if (isset($_GET["code"]) && !empty($_GET["code"])) {
            $code = $this->filterText($_GET["code"]);
            $where .= " AND `products`.`code` = '$code'";
        }

        if (isset($_GET["data-inicio"]) && !empty($_GET["data-inicio"])) {
            $dataInicio = $this->filterText($_GET["data-inicio"]);
            $where .= " AND `transactions_history`.`created_at` >= '$dataInicio 00:00:00'";
        }

        if (isset($_GET["data-fim"]) && !empty($_GET["data-fim"])) {
            $dataFim = $this->filterText($_GET["data-fim"]);
            $where .= " AND `transactions_history`.`created_at` <= '$dataFim 23:59:59'";
        }

        if (isset($_GET["action"]) && $_GET["action"] == "exportar") {
            $devolucoes = $this->historicoModel->getAll($transaction_type_ID, 1, 1000000, $where);
            $transactions = $devolucoes["transactions"];

            $estoqueModel = new Estoque();
            $stockOptions = array_column($estoqueModel->getAll($this->userPermissionManager->stockIds())->fetch_all(MYSQLI_ASSOC), 'name');
            foreach ($transactions as $t) {
                $stockOptions[] = $t['from_stock_name'];
                $stockOptions[] = $t['to_stock_name'];
            }
            $stockOptions = array_values(array_unique(array_filter($stockOptions, function ($v) {
                return $v !== null && $v !== '';
            })));

            PhpExporter::exportToExcel(
                ['Produto', 'Quantidade', 'Origem', 'Destino', 'Data', 'Observação'],
                array_map(function ($devolucao) {
                    return [
                        $devolucao["code"],
                        $devolucao["quantity"],
                        $devolucao["from_stock_name"],
                        $devolucao["to_stock_name"],
                        date("d/m/Y H:i", strtotime($devolucao["created_at"])),
                        $devolucao["observation"],
                    ];
                }, $transactions),
                $exportFileName,
                [
                    ['column' => 3, 'options' => $stockOptions],
                    ['column' => 4, 'options' => $stockOptions],
                ]
            );

            return;
        }

        $page = isset($_GET["page"]) && is_numeric($_GET["page"]) ? $_GET["page"] : 1;
        $limit = 50;

        $transactions = $this->historicoModel->getAll($transaction_type_ID, $page, $limit, $where);
        return [
            "transactions" => $transactions["transactions"],
            "pageCount" => $transactions["pageCount"]
        ];
    }
}
