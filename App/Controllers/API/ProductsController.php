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

        $email = $this->pdo->prepare("SELECT * FROM products WHERE product_id = ?");
        $email->execute([$productId]);
        $product = $email->fetch();

        if ($product['product'] !== 'email') {
            echo json_encode([
                'status' => 'error',
                'message' => 'Invalid product type'
            ]);
            return;
        }

        $emails = $this->pdo->prepare("SELECT * FROM iruap_professional_mails WHERE product_id = ?");
        $emails->execute([$productId]);

        $planMails = $emails->fetchAll(PDO::FETCH_ASSOC);

        if ($product['product_name'] === "email_basic" && count($planMails) > 1) {
            echo json_encode([
                'status' => 'error',
                'message' => 'You have reached the maximum number of email accounts for this product.'
            ]);
            return;
        } 

        if ($product['product_name'] === "email_professional" && count($planMails) > 5) {
            echo json_encode([
                'status' => 'error',
                'message' => 'You have reached the maximum number of email accounts for this product.'
            ]);
            return;
        }
        
        if ($product['product_name'] === "email_premium" && count($planMails) > 10) {
            echo json_encode([
                'status' => 'error',
                'message' => 'You have reached the maximum number of email accounts for this product.'
            ]);
            return;
        }

        $hosting = $this->pdo->prepare("SELECT * FROM hosting WHERE product_id = ?");
        $hosting->execute([$productId]);
        $hostingDetails = $hosting->fetch();

        if (!$hostingDetails) {
            echo json_encode([
                'status' => 'error',
                'message' => 'Product not found or does not belong to the user'
            ]);
            return;
        }

        $username = $hostingDetails['username']; 

        // echo json_encode([
        //     'status' => "success",
        //     'hostname' => $this->whmHostname,
        //     'whmUsername' => $this->whmUsername,
        //     'whmToken' => $this->whmApiToken,
        //     'username' => $username,
        // ]);

        $url = "https://{$this->whmHostname}:2087/json-api/cpanel";

        $data = [
            // WHM API 1
            'api.version' => 1,

            // Identify the customer's cPanel account
            'cpanel_jsonapi_user' => strtolower($username),
            'cpanel_jsonapi_apiversion' => 3,
            'cpanel_jsonapi_module' => 'Email',
            'cpanel_jsonapi_func' => 'add_pop',

            // Mailbox details
            'email' => $mailbox,
            'domain' => $domain,
            'password' => $password,
            'quota' => $quota,
            'send_welcome_email' => 0
        ];

        $ch = curl_init();

        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($data),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                "Authorization: whm {$this->whmUsername}:{$this->whmApiToken}"
            ],
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_TIMEOUT => 30
        ]);

        $response = curl_exec($ch);

        if (curl_errno($ch)) {
            $error = curl_error($ch);
            curl_close($ch);

            echo json_encode([
                'status' => "error",
                'message' => $error
            ]);
            return;
        }

        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        curl_close($ch);

        $result = json_decode($response, true);

        if (!is_array($result)) {
            echo json_encode([
                'status' => "error",
                'message' => 'Invalid response from WHM server'
            ]);
            return;
        }

        /*
        * Check HTTP response
        */
        if ($httpCode !== 200) {
            echo json_encode([
                'status' => 'error',
                'message' => 'WHM HTTP request failed',
                'http_code' => $httpCode
            ]);
            return;
        }

        /*
        * Check the cPanel UAPI response
        */
        $uapiResult = $result['result'] ?? null;

        if (
            !is_array($uapiResult) ||
            (int) ($uapiResult['status'] ?? 0) !== 1
        ) {
            echo json_encode([
                'status' => 'error',
                'message' => $uapiResult['errors'][0] ??
                            'Unable to create email account'
            ]);
            return;
        }

        $emailId = uniqid('email_', true);

        $createMailDatabase = $this->pdo->prepare("INSERT INTO `iruap_professional_mails` (`user_id`, `product_id`, `email_id`, `mailbox`, `domain`, `password`) VALUES (?, ?, ?, ?, ?, ?)");
        $createMailDatabase->execute([$this->userId, $productId, $emailId, $mailbox, $domain, $password]);

        if ($createMailDatabase->rowCount() === 0) {
            echo json_encode([
                'status' => "error",
                'message' => 'Failed to save email account to database'
            ]);
            return;
        }

        echo json_encode([
            'status' => "success",
            'message' => 'Email account created successfully',
            'email' => $mailbox . '@' . $domain,
            'details' => $hostingDetails,
            'data' => $data,
            'mails' => count($planMails),
        ]);
    }
}