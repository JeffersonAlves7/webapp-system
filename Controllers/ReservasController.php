<?php
require_once "Models/Estoque.php";
require_once "Models/Lancamento.php";
require_once "Controllers/_Controller.php";

class ReservasController extends _Controller
{
    private $estoquesModel = null;
    private $lancamentoModel = null;

    public function __construct()
    {
        parent::__construct("Reservas");

        $this->verifyReadPermission();
        $this->estoquesModel = new Estoque();
        $this->lancamentoModel = new Lancamento();
    }

    public function index()
    {
        if ($_SERVER["REQUEST_METHOD"] == "POST") {
        }

        $page = 1;
        $where = "r.confirmed = 0 AND " . $this->userPermissionManager->stockFilter("r.stock_ID");

        if (isset($_GET["page"])) {
            $page = $_GET["page"];
        }
        if (isset($_GET["code"]) && $_GET["code"] != "") {
            $where .= "AND p.`code` LIKE \"%" . $this->filterText($_GET["code"]) . "%\"";
        }
        if (isset($_GET["client"]) && $_GET["client"] != "") {
            $where .= "AND `client_name` LIKE \"%" . $this->filterText($_GET["client"]) . "%\"";
        }

        $stocks = $this->estoquesModel->getAll($this->userPermissionManager->stockIds());
        $dados = $this->lancamentoModel->getAllReserves($page, 50, $where);

        $this->view("Reservas", [
            "stocks" => $stocks,
            "reserves" => $dados["reserves"],
            "pageCount" => $dados["pageCount"]
        ]);
    }

    public function cancelar()
    {
        if ($_SERVER["REQUEST_METHOD"] != "POST") {
            exit(0);
        }

        $this->verifyDeletePermission();

        $ID = $this->requireId($_POST["ID"] ?? null);
        $this->requireStock($this->lancamentoModel->reserveStock($ID));

        $this->lancamentoModel->deleteReserve($ID);
        header("Location: /reservas");
    }

    public function confirmar()
    {
        if ($_SERVER["REQUEST_METHOD"] != "POST") {
            exit(0);
        }

        $this->verifyWritePermission();

        $ID = $this->requireId($_POST["ID"] ?? null);
        $this->requireStock($this->lancamentoModel->reserveStock($ID));

        $this->lancamentoModel->confirmReserve($ID);
        header("Location: /reservas");
    }
}
