<?php

namespace App\Controllers\API;

use PDO;
use App\Core\DB;
use Dotenv\Dotenv;

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

class ProductsController{
    protected $pdo;
    protected $whmUsername;
    protected $whmApiToken;
    protected $whmHostname;
    protected $adminId;

    public function __construct() {
        $dotenv = Dotenv::createImmutable(__DIR__ . '/../../../');
        $dotenv->load();
        $this->pdo = DB::connection();

        $this->adminId = $_SESSION['admin']['user_id'];

        $this->whmUsername = $_ENV['WHM_USERNAME'] ?? null;
        $this->whmApiToken = $_ENV['WHM_API_TOKEN'] ?? null;
        $this->whmHostname = $_ENV['WHM_HOST'] ?? null;
    }

    public function GetClientsEmails(){
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            echo json_encode(['status' => 'error', 'message' => 'Invalid request method']);
            return;
        }

        if (!isset($_SESSION['admin'])){
            echo json_encode(['status' => 'error', 'message' => 'You do not have permission']);
            return;
        }

        $getMails = $this->pdo->prepare("SELECT * FROM products WHERE product = ?");
        $getMails->execute(["email"]);
        $mails = $getMails->fetchAll();

        echo json_encode([
            'status' => 'success',
            'message' => 'Mails retrieved successfully',
            'mails' => $mails
        ]);
    }

    public function CreateMailbox(){
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['status' => 'error', 'message' => 'Invalid request method']);
            return;
        }

        $data = json_decode(file_get_contents("php://input"), true);

        $mailbox  = trim($data['mailbox'] ?? '');
        $domain    = trim($data['domain'] ?? '');
        $password  = $data['password'] ?? '';
        $productId = $data['id'] ?? '';
        $quota    = $data['quota'] ?? 1024;

        echo json_encode([
            'status' => "success",
            'data' => $data
        ]);
    }
}