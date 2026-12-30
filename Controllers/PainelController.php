<?php
require_once "Controllers/_Controller.php";
require_once "Models/User.php";

class PainelController extends _Controller
{
    private $userModel;

    public function __construct()
    {
        parent::__construct("Painel");
        if (!$this->userPermissionManager->isAdmin()) {
            $this->deny();
        }

        $this->verifyReadPermission();
        $this->verifyWritePermission();
        $this->verifyDeletePermission();

        $this->userModel = new User();
    }

    public function index()
    {
        $this->view("Painel/index");
    }

    public function access()
    {
        header("Content-Type: application/json; charset=utf-8");
        $access = new UserAccess();
        try {
            if ($_SERVER['REQUEST_METHOD'] === 'GET') {
                $data = $access->options();
                if (isset($_GET['user_ID'])) {
                    $data['access'] = $access->get($this->positiveId($_GET['user_ID']));
                }
                echo json_encode($data);
                return;
            }
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                http_response_code(405);
                return;
            }
            if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/json') {
                http_response_code(415);
                return;
            }
            $data = json_decode(file_get_contents('php://input'), true, 16, JSON_THROW_ON_ERROR);
            $id = $this->positiveId($data['user_ID'] ?? null);
            $group = $this->positiveId($data['group_ID'] ?? null);
            if ($id === (int) $this->user['id']) {
                $this->deny();
            }
            $access->replace($id, $group, $data['sectors'] ?? null, $data['stocks'] ?? null);
            echo json_encode(['success' => true]);
        } catch (InvalidArgumentException | JsonException | TypeError | mysqli_sql_exception $error) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Usuário, grupo ou vínculos inválidos']);
        }
    }

    private function positiveId($value)
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id || is_bool($value)) {
            throw new InvalidArgumentException();
        }
        return $id;
    }

    public function usuarios()
    {
        $sucesso = isset($_SESSION["sucesso"]) && $_SESSION["sucesso"];
        unset($_SESSION["sucesso"]);
        $mensagem_erro = isset($_SESSION["mensagem_erro"]) ? $_SESSION["mensagem_erro"] : "";
        unset($_SESSION["mensagem_erro"]);

        if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST["_method"])) {
            if ($_POST["_method"] == "delete" && isset($_POST["user_ID"])) {
                if ((int) $_POST["user_ID"] === (int) $this->user['id']) {
                    $this->deny();
                }
                try {
                    $this->userModel->deleteUser($_POST["user_ID"]);
                    $_SESSION["sucesso"] = true;
                } catch (Exception $e) {
                    $_SESSION["mensagem_erro"] = "Erro ao deletar usuário!";
                }

                header("Location: /painel");
                exit;
            }
        }

        $page = 1;
        if (isset($_GET["page"])) {
            $page = $_GET["page"];
        }

        $usersData = $this->userModel->getAllUsers($page);

        $this->view("Painel/usuarios", [
            "users" => $usersData["users"],
            "pageCount" => $usersData["pageCount"],
            "groups" => $this->userModel->getGroups(),
            "page" => $page
        ]);
    }

    public function grupos()
    {
        if (
            $_SERVER["REQUEST_METHOD"] == "POST"
            && isset($_POST["_method"])
            && $_POST["_method"] == "GET"
        ) {
            $permissions = $this->userModel->getGroupsPermissions($_POST["group_ID"]);
            echo json_encode($permissions);
            exit;
        }

        $mensagem_erro = isset($_SESSION["mensagem_erro"]) ? $_SESSION["mensagem_erro"] : "";
        unset($_SESSION["mensagem_erro"]);

        $sucesso = isset($_SESSION["sucesso"]) && $_SESSION["sucesso"];
        unset($_SESSION["sucesso"]);


        $groups = $this->userModel->getGroups();

        $this->view("Painel/grupos", [
            "groups" => $groups
        ]);
    }

    public function createGroup()
    {
        if ($_SERVER["REQUEST_METHOD"] == "POST") {
            $groupName = $_POST["groupName"];
            try {
                $this->userModel->createGroup($groupName);
                $_SESSION["sucesso"] = true;
            } catch (Exception $e) {
                $_SESSION["mensagem_erro"] = "Erro ao criar grupo!";
            }


            header("Location: /painel/grupos");
            exit;
        }
    }

    public function updateGroupPermissions()
    {
        if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST["_method"]) && $_POST["_method"] == "PUT") {
            $group_ID = $_POST["group_ID"];
            $permissions = $_POST["permissions"];

            try {
                $affected_rows = $this->userModel->updateGroupPermissions($group_ID, $permissions);
                echo json_encode([
                    "success" => true,
                    "affected_rows" => $affected_rows
                ]);
                $_SESSION["sucesso"] = true;
            } catch (Exception $e) {
                $_SESSION["mensagem_erro"] = "Erro ao atualizar permissões!";
                $_SESSION["error"] = $e->getMessage();
            }
        }

        header("Location: /painel/grupos");
        exit;
    }

    public function updateUser()
    {
        // Rota que sera chamada para atualizar um usuário atraves de um fetch no front-end
        if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST["user_ID"])) {
            $id = $this->requireId($_POST["user_ID"]);
            $types = "";
            $properties = array();

            if (isset($_POST["group_ID"]) && $_POST["group_ID"] != "") {
                $group = $this->requireId($_POST["group_ID"]);
                $current = (new UserAccess())->get($id);
                if ($group !== (int) $current['group_ID'] && ($current['scoped'] || $id === (int) $this->user['id'])) {
                    $this->deny();
                }
                if ($group !== (int) $current['group_ID']) {
                    $groups = array_column((new UserAccess())->options()['groups'], 'role_code', 'ID');
                    if (!array_key_exists($group, $groups) || $groups[$group] !== null) {
                        $this->deny();
                    }
                    $types .= "i";
                    $properties["group_ID"] = $group;
                }
            }

            if (isset($_POST["active"]) && $_POST["active"] != "") {
                if (!in_array($_POST["active"], ["0", "1"], true) ||
                    ($id === (int) $this->user['id'] && !$_POST["active"])) {
                    $this->deny();
                }
                $types .= "i";
                $properties["active"] = $_POST["active"];
            }

            if ($types != "") {
                try {
                    $this->userModel->updateUser($id, $types, $properties);
                    echo json_encode([
                        "success" => true
                    ]);
                } catch (Exception $e) {
                    echo json_encode([
                        "success" => false,
                        "message" => "Erro ao atualizar usuário!"
                    ]);
                }
            }
        }

        exit;
    }

    public function deleteGroup()
    {
        if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST["group_ID"])) {
            try {
                $this->userModel->deleteGroup($_POST["group_ID"]);
                $_SESSION["sucesso"] = true;
            } catch (Exception $e) {
                $_SESSION["mensagem_erro"] = "Erro ao deletar grupo!";
            }
        }

        header("Location: /painel/grupos");
        exit;
    }
}
