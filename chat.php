<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

header('Content-Type: application/json');

/* Gera um código de sala aleatório com letras e números */
function generateRoomCode($length = 5) {
    return substr(str_shuffle('0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ'), 0, $length);
}

/* Gera uma cor aleatória "constrangida" para evitar tons extremos (muito claros ou muito escuros) */
function generateRandomColorConstrained() {
    // Evita extremos: valor de cada canal entre 40 e 215
    $r = rand(40, 215);
    $g = rand(40, 215);
    $b = rand(40, 215);
    return sprintf('#%02X%02X%02X', $r, $g, $b);
}

/* Gera um apelido aleatório para o usuário */
function generateNickname($length = 6) {
    return substr(str_shuffle('0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ'), 0, $length);
}

$roomsFilename = 'chat_rooms.json';

/* Carrega as salas existentes do arquivo JSON */
$rooms = file_exists($roomsFilename) ? json_decode(file_get_contents($roomsFilename), true) : [];

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action'])) {
        $action = $_GET['action'];
        
        // (1) Carregar mensagens e o número de usuários da sala
        if ($action === 'loadMessages' && isset($_GET['roomCode'])) {
            $roomCode = $_GET['roomCode'];
            if (isset($rooms[$roomCode])) {
                $responseData = [
                    'messages' => $rooms[$roomCode]['messages'],
                    'userCount' => $rooms[$roomCode]['userCount']
                ];
                echo json_encode($responseData);
            } else {
                http_response_code(404);
                echo json_encode(['error' => 'Sala não existe mais']);
            }
        }
        // (2) Criar sala
        elseif ($action === 'createRoom') {
            $roomCode = generateRoomCode();
            if (!isset($rooms[$roomCode])) {
                $rooms[$roomCode] = [
                    'messages' => [],
                    'userCount' => 0,
                    'users' => []
                ];
                file_put_contents($roomsFilename, json_encode($rooms));
                echo json_encode(['roomCode' => $roomCode]);
            } else {
                echo json_encode(['error' => 'Erro ao criar a sala. Tente novamente.']);
            }
        }
        // (3) Entrar em sala
        elseif ($action === 'joinRoom' && isset($_GET['roomCode'])) {
            $roomCode = $_GET['roomCode'];
            if (isset($rooms[$roomCode])) {
                // Verifica se o usuário já tem nickname e cor (persistência)
                $nickname = isset($_GET['nickname']) ? $_GET['nickname'] : generateNickname();
                $color = isset($_GET['color']) ? $_GET['color'] : generateRandomColorConstrained();
                
                // Se o nickname já existe na sala, não incrementa o userCount
                if (!isset($rooms[$roomCode]['users'][$nickname])) {
                    $rooms[$roomCode]['userCount'] += 1;
                }
                
                $rooms[$roomCode]['users'][$nickname] = $color;
                file_put_contents($roomsFilename, json_encode($rooms));
                
                echo json_encode(['nickname' => $nickname, 'color' => $color]);
            } else {
                http_response_code(404);
                echo json_encode(['error' => 'Sala não encontrada']);
            }
        }
    }
    elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['action'])) {
        $action = $_GET['action'];
        
        // (4) Salvar mensagens enviadas pelo usuário
        if ($action === 'saveMessages') {
            $input = json_decode(file_get_contents('php://input'), true);
            $roomCode = $input['roomCode'];
            $messages = $input['messages'];
            
            if (isset($rooms[$roomCode])) {
                $rooms[$roomCode]['messages'] = $messages;
                file_put_contents($roomsFilename, json_encode($rooms));
                echo json_encode(['status' => 'success']);
            } else {
                http_response_code(404);
                echo json_encode(['error' => 'Sala não encontrada']);
            }
        }
        // (5) Upload de mídia (imagem ou vídeo)
        elseif ($action === 'uploadMedia') {
            $roomCode = $_POST['roomCode'];
            $nickname = $_POST['nickname'];
            
            if (isset($rooms[$roomCode])) {
                $target_dir = "uploads/";
                if (!file_exists($target_dir)) {
                    mkdir($target_dir, 0777, true);
                }
                $filename = basename($_FILES["file"]["name"]);
                $target_file = $target_dir . uniqid() . "_" . $filename;
                $fileType = strtolower(pathinfo($target_file, PATHINFO_EXTENSION));

                // Tipos de arquivo permitidos
                $allowedImageTypes = ['jpg', 'jpeg', 'png', 'gif'];
                $allowedVideoTypes = ['mp4', 'webm', 'ogg'];
                $allowedDocumentTypes = ['pdf', 'doc', 'docx', 'xls', 'xlsx'];
                $blockedTypes = ['zip', 'rar', 'bat', 'cmd', 'ini', 'exe', 'php', 'js', 'html', 'css']; // Adiciona bloqueio de tipos suspeitos

                // Verifica se o tipo de arquivo é permitido
                if (in_array($fileType, $blockedTypes)) {
                    http_response_code(400);
                    echo json_encode(['error' => 'Tipo de arquivo bloqueado por segurança.']);
                    return;
                }

                $isImage = in_array($fileType, $allowedImageTypes);
                $isVideo = in_array($fileType, $allowedVideoTypes);
                $isDocument = in_array($fileType, $allowedDocumentTypes);

                if (!$isImage && !$isVideo && !$isDocument) {
                    http_response_code(400);
                    echo json_encode(['error' => 'Tipo de arquivo não suportado.']);
                    return;
                }

                if (move_uploaded_file($_FILES["file"]["tmp_name"], $target_file)) {
                    $mediaMessage = [
                        'nickname' => $nickname,
                        'timestamp' => time(),
                        'color' => $rooms[$roomCode]['users'][$nickname],
                        'text' => 'Mídia enviada' // Texto padrão
                    ];
                    
                    if ($isImage) {
                        $mediaMessage['photo'] = $target_file;
                        unset($mediaMessage['text']);
                    } elseif ($isVideo) {
                        $mediaMessage['video'] = $target_file;
                        unset($mediaMessage['text']);
                    } elseif ($isDocument) {
                        $mediaMessage['document'] = $target_file;
                        unset($mediaMessage['text']);
                    }
                    
                    $rooms[$roomCode]['messages'][] = $mediaMessage;
                    file_put_contents($roomsFilename, json_encode($rooms));
                    echo json_encode(['status' => 'success', 'mediaUrl' => $target_file]);
                } else {
                    http_response_code(500);
                    echo json_encode(['error' => 'Falha ao enviar o arquivo']);
                }
                
            } else {
                http_response_code(404);
                echo json_encode(['error' => 'Sala não encontrada']);
            }
        }
    }
    elseif ($_SERVER['REQUEST_METHOD'] === 'DELETE' && isset($_GET['action'])) {
        $action = $_GET['action'];
        
        // (6) Limpar mensagens (mantém a sala ativa e o contador de usuários)
        if ($action === 'clearMessages') {
            $roomCode = $_GET['roomCode'];
            if (isset($rooms[$roomCode])) {
                // Remove arquivos de mídia associados às mensagens
                foreach ($rooms[$roomCode]['messages'] as $message) {
                    if (isset($message['photo']) && file_exists($message['photo'])) {
                        unlink($message['photo']);
                    }
                    if (isset($message['video']) && file_exists($message['video'])) {
                        unlink($message['video']);
                    }
                }
                $rooms[$roomCode]['messages'] = [];
                file_put_contents($roomsFilename, json_encode($rooms));
                echo json_encode(['status' => 'success']);
            } else {
                http_response_code(404);
                echo json_encode(['error' => 'Sala não encontrada']);
            }
        }
        // (7) Sair da sala: remove o usuário e, se for o último, exclui a sala
        elseif ($action === 'leaveRoom') {
            $roomCode = $_GET['roomCode'];
            $nickname = $_GET['nickname'];
            if (isset($rooms[$roomCode]) && isset($rooms[$roomCode]['users'][$nickname])) {
                // Apenas remove o usuário da lista, o userCount será decrementado
                // A lógica de decremento de userCount e exclusão de sala está correta
                unset($rooms[$roomCode]['users'][$nickname]);
                $rooms[$roomCode]['userCount'] -= 1;
                
                if ($rooms[$roomCode]['userCount'] <= 0) {
                    // Remove arquivos de mídia antes de excluir a sala
                    foreach ($rooms[$roomCode]['messages'] as $message) {
                        if (isset($message['photo']) && file_exists($message['photo'])) {
                            unlink($message['photo']);
                        }
                        if (isset($message['video']) && file_exists($message['video'])) {
                            unlink($message['video']);
                        }
                        if (isset($message['document']) && file_exists($message['document'])) {
                            unlink($message['document']);
                        }
                    }
                    unset($rooms[$roomCode]);
                }
                file_put_contents($roomsFilename, json_encode($rooms));
                echo json_encode(['status' => 'success']);
            } else {
                http_response_code(404);
                echo json_encode(['error' => 'Sala ou usuário não encontrado']);
            }
        }
    }
    else {
        echo json_encode(['error' => 'Ação inválida ou método HTTP não suportado']);
    }
} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}
?>
