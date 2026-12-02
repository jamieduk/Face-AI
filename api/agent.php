<?php
declare(strict_types=1);

require __DIR__ . '/../lib.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' && ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    face_json_out(['error' => 'Use POST.'], 405);
}

face_session_start();
$username=face_current_username();
$input=face_json_in();
if ($input === [] && $_POST !== []) {
    $input=$_POST;
}
$action=(string) ($input['action'] ?? ($_GET['action'] ?? 'bootstrap'));

if (!in_array($action, ['bootstrap', 'ping'], true)) {
    face_require_csrf();
}

function face_agent_item_id(mixed $id): string
{
    $id=trim((string) $id);
    return preg_match('/^[a-f0-9]{8,64}$/', $id) ? $id : '';
}

function face_agent_add_item(string $username, string $store, array $item): array
{
    return face_data_update($username, $store, static function (array $items) use ($item): array {
        $items[]=$item;
        if (count($items) > 200) {
            $items=array_slice($items, -200);
        }
        return array_values($items);
    }, []);
}

function face_agent_delete_item(string $username, string $store, string $id): array
{
    return face_data_update($username, $store, static function (array $items) use ($id): array {
        return array_values(array_filter($items, static fn($item): bool => !is_array($item) || (string) ($item['id'] ?? '') !== $id));
    }, []);
}

function face_agent_bootstrap(string $username): array
{
    $conversation=face_conversation_ensure_active($username);
    return [
        'ok' => true,
        'username' => $username,
        'csrf' => face_csrf_token(),
        'profile' => face_user_profile($username),
        'notes' => face_data_read($username, 'notes', []),
        'tasks' => face_data_read($username, 'tasks', []),
        'wishlist' => face_data_read($username, 'wishlist', []),
        'memory' => face_data_read($username, 'memory', []),
        'chat' => array_slice(is_array($conversation['messages'] ?? null) ? $conversation['messages'] : [], -120),
        'activeConversationId' => (string) $conversation['id'],
        'conversations' => face_conversation_list($username),
        'ebaySites' => face_ebay_sites(),
        'serverTime' => face_now_iso(),
    ];
}

if ($action === 'ping') {
    face_json_out(['ok' => true, 'username' => $username]);
}

if ($action === 'bootstrap') {
    face_json_out(face_agent_bootstrap($username));
}

if ($action === 'set-username') {
    $new=face_set_username((string) ($input['username'] ?? ''));
    if ($new === null) {
        face_json_out(['error' => 'Use 2-32 letters, numbers, underscores or dashes.'], 400);
    }
    face_json_out(face_agent_bootstrap($new));
}

if ($action === 'profile.save') {
    $current=face_user_profile($username);
    $profile=$input['profile'] ?? [];
    if (!is_array($profile)) {
        face_json_out(['error' => 'Invalid profile.'], 400);
    }

    $textFields=['name' => 80, 'location' => 80, 'currency' => 8, 'timezone' => 64, 'ebayExclusions' => 160];
    foreach ($textFields as $field => $max) {
        if (array_key_exists($field, $profile)) {
            $value=trim((string) $profile[$field]);
            $value=(string) preg_replace('/\s+/u', ' ', $value);
            if (mb_strlen($value) > $max) {
                $value=mb_substr($value, 0, $max);
            }
            $current[$field]=$value;
        }
    }
    if (array_key_exists('ebaySite', $profile)) {
        $site=trim((string) $profile['ebaySite']);
        $current['ebaySite']=array_key_exists($site, face_ebay_sites()) ? $site : 'ebay.co.uk';
    }
    $current['username']=$username;
    face_data_write($username, 'profile', $current);
    face_json_out(['ok' => true, 'profile' => face_user_profile($username)]);
}

if ($action === 'notes.add') {
    $text=face_trim_text((string) ($input['text'] ?? ''), 4000);
    if ($text === '') {
        face_json_out(['error' => 'Nothing to save.'], 400);
    }
    $item=['id' => face_new_id(), 'text' => $text, 'created' => time()];
    $items=face_agent_add_item($username, 'notes', $item);
    face_json_out(['ok' => true, 'item' => $item, 'items' => $items]);
}

if ($action === 'notes.delete') {
    $id=face_agent_item_id($input['id'] ?? '');
    $items=face_agent_delete_item($username, 'notes', $id);
    face_json_out(['ok' => true, 'items' => $items]);
}

if ($action === 'tasks.add') {
    $text=face_trim_text((string) ($input['text'] ?? ''), 4000);
    if ($text === '') {
        face_json_out(['error' => 'Nothing to add.'], 400);
    }
    $item=['id' => face_new_id(), 'text' => $text, 'done' => false, 'created' => time()];
    $items=face_agent_add_item($username, 'tasks', $item);
    face_json_out(['ok' => true, 'item' => $item, 'items' => $items]);
}

if ($action === 'tasks.toggle') {
    $id=face_agent_item_id($input['id'] ?? '');
    $items=face_data_update($username, 'tasks', static function (array $items) use ($id): array {
        foreach ($items as &$item) {
            if (is_array($item) && (string) ($item['id'] ?? '') === $id) {
                $item['done']=empty($item['done']);
            }
        }
        unset($item);
        return array_values($items);
    }, []);
    face_json_out(['ok' => true, 'items' => $items]);
}

if ($action === 'tasks.delete') {
    $id=face_agent_item_id($input['id'] ?? '');
    $items=face_agent_delete_item($username, 'tasks', $id);
    face_json_out(['ok' => true, 'items' => $items]);
}

if ($action === 'memory.add') {
    $text=face_trim_text((string) ($input['text'] ?? ''), 4000);
    if ($text === '') {
        face_json_out(['error' => 'Nothing to remember.'], 400);
    }
    $item=['id' => face_new_id(), 'text' => $text, 'created' => time()];
    $items=face_agent_add_item($username, 'memory', $item);
    face_json_out(['ok' => true, 'item' => $item, 'items' => $items]);
}

if ($action === 'memory.delete') {
    $id=face_agent_item_id($input['id'] ?? '');
    $items=face_agent_delete_item($username, 'memory', $id);
    face_json_out(['ok' => true, 'items' => $items]);
}

if ($action === 'wishlist.add') {
    $query=trim((string) ($input['query'] ?? $input['text'] ?? ''));
    $query=(string) preg_replace('/\s+/u', ' ', $query);
    if ($query === '') {
        face_json_out(['error' => 'Give the search some terms.'], 400);
    }
    if (mb_strlen($query) > 500) {
        $query=mb_substr($query, 0, 500);
    }
    $profile=face_user_profile($username);
    $url=face_ebay_url($query, [
        'site' => $profile['ebaySite'],
        'exclusions' => $profile['ebayExclusions'],
        'ukOnly' => true,
    ]);
    $item=[
        'id' => face_new_id(),
        'query' => $query,
        'url' => $url,
        'created' => time(),
    ];
    $items=face_agent_add_item($username, 'wishlist', $item);
    face_json_out(['ok' => true, 'item' => $item, 'items' => $items]);
}

if ($action === 'wishlist.delete') {
    $id=face_agent_item_id($input['id'] ?? '');
    $items=face_agent_delete_item($username, 'wishlist', $id);
    face_json_out(['ok' => true, 'items' => $items]);
}

if ($action === 'chat.append') {
    $role=(string) ($input['role'] ?? '');
    if (!in_array($role, ['user', 'assistant'], true)) {
        face_json_out(['error' => 'Invalid message role.'], 400);
    }
    $content=face_trim_text((string) ($input['content'] ?? ''), 20000);
    if ($content === '') {
        face_json_out(['error' => 'Nothing to save.'], 400);
    }
    $id=(string) ($input['conversationId'] ?? face_active_conversation_id());
    if ($id === '' || face_conversation_read($username, $id) === null) {
        $conversation=face_conversation_ensure_active($username);
        $id=(string) $conversation['id'];
    } else {
        face_set_active_conversation($id);
    }
    $conversation=face_conversation_append($username, $id, $role, $content);
    face_json_out([
        'ok' => true,
        'saved' => ['role' => $role, 'content' => $content, 'ts' => time()],
        'conversationId' => $id,
        'count' => count($conversation['messages']),
        'meta' => face_conversation_meta($conversation),
    ]);
}

if ($action === 'chat.clear') {
    $list=face_conversation_list($username);
    $active=face_active_conversation_id();
    if ($active !== '') {
        face_conversation_delete($username, $active);
    }
    $conversation=face_conversation_create($username);
    face_json_out([
        'ok' => true,
        'activeConversationId' => (string) $conversation['id'],
        'conversations' => face_conversation_list($username),
        'chat' => [],
    ]);
}

if ($action === 'chat.load') {
    $id=(string) ($input['id'] ?? face_active_conversation_id());
    $conversation=face_conversation_read($username, $id);
    if ($conversation === null) {
        $conversation=face_conversation_ensure_active($username);
    } else {
        face_set_active_conversation($id);
    }
    face_json_out([
        'ok' => true,
        'chat' => array_slice($conversation['messages'] ?? [], -120),
        'activeConversationId' => (string) $conversation['id'],
        'conversation' => face_conversation_meta($conversation),
    ]);
}

if ($action === 'conversations.list') {
    face_json_out([
        'ok' => true,
        'conversations' => face_conversation_list($username),
        'activeConversationId' => face_active_conversation_id(),
    ]);
}

if ($action === 'conversations.new') {
    $conversation=face_conversation_create($username);
    face_json_out([
        'ok' => true,
        'activeConversationId' => (string) $conversation['id'],
        'conversation' => face_conversation_meta($conversation),
        'conversations' => face_conversation_list($username),
        'chat' => [],
    ]);
}

if ($action === 'conversations.open') {
    $id=(string) ($input['id'] ?? '');
    $conversation=face_conversation_read($username, $id);
    if ($conversation === null) {
        face_json_out(['error' => 'Conversation not found.'], 404);
    }
    face_set_active_conversation($id);
    face_json_out([
        'ok' => true,
        'activeConversationId' => $id,
        'conversation' => face_conversation_meta($conversation),
        'chat' => array_slice($conversation['messages'] ?? [], -120),
        'conversations' => face_conversation_list($username),
    ]);
}

if ($action === 'conversations.delete') {
    $id=(string) ($input['id'] ?? '');
    face_conversation_delete($username, $id);
    $active=face_active_conversation_id();
    if ($active === '' || face_conversation_read($username, $active) === null) {
        $conversation=face_conversation_create($username);
        $active=(string) $conversation['id'];
    }
    face_json_out([
        'ok' => true,
        'activeConversationId' => $active,
        'conversations' => face_conversation_list($username),
    ]);
}

if ($action === 'conversations.clear' || $action === 'history.clear') {
    face_conversation_clear_all($username);
    $conversation=face_conversation_create($username);
    face_json_out([
        'ok' => true,
        'activeConversationId' => (string) $conversation['id'],
        'conversations' => face_conversation_list($username),
        'chat' => [],
    ]);
}

if ($action === 'conversations.share') {
    $id=(string) ($input['id'] ?? face_active_conversation_id());
    $conversation=face_conversation_read($username, $id);
    if ($conversation === null) {
        face_json_out(['error' => 'Conversation not found.'], 404);
    }
    $token=face_share_create($username, $conversation);
    face_json_out([
        'ok' => true,
        'token' => $token,
        'url' => face_share_url($token),
    ]);
}

if ($action === 'conversations.search') {
    $query=trim((string) ($input['query'] ?? ''));
    face_json_out([
        'ok' => true,
        'results' => face_conversation_search($username, $query, 30),
    ]);
}

if ($action === 'ebay.build') {
    $query=trim((string) ($input['query'] ?? ''));
    if ($query === '') {
        face_json_out(['error' => 'Give the search some terms.'], 400);
    }
    $profile=face_user_profile($username);
    $options=[
        'site' => (string) ($input['site'] ?? $profile['ebaySite']),
        'exclusions' => (string) ($input['exclusions'] ?? $profile['ebayExclusions']),
        'ukOnly' => true,
    ];
    if (!empty($input['buyItNow'])) {
        $options['buyItNow']=true;
    }
    if (!empty($input['cheapest'])) {
        $options['cheapest']=true;
    }
    if (!empty($input['condition'])) {
        $options['condition']=(string) $input['condition'];
    }
    face_json_out([
        'ok' => true,
        'query' => $query,
        'url' => face_ebay_url($query, $options),
    ]);
}

if ($action === 'data.export') {
    face_json_out([
        'ok' => true,
        'data' => [
            'username' => $username,
            'exportedAt' => face_now_iso(),
            'profile' => face_user_profile($username),
            'notes' => face_data_read($username, 'notes', []),
            'tasks' => face_data_read($username, 'tasks', []),
            'wishlist' => face_data_read($username, 'wishlist', []),
            'memory' => face_data_read($username, 'memory', []),
            'conversations' => face_conversation_list($username),
            'ragDocs' => face_rag_public_index($username),
        ],
    ]);
}

face_json_out(['error' => 'Unknown action.'], 400);
