<?php

declare(strict_types=1);

namespace Ostaddehdari\EitaaClient;

use InvalidArgumentException;
use Ostaddehdari\EitaaClient\Protocol\TlObjects;
use Ostaddehdari\EitaaClient\Protocol\TlPacket;
use Ostaddehdari\EitaaClient\Transport\BinaryTransport;
use Ostaddehdari\EitaaClient\Transport\CurlTransport;
use UnexpectedValueException;

final readonly class MessagingClient
{
    public function __construct(
        private AuthSession $session,
        private BinaryTransport $api = new CurlTransport(),
        private BinaryTransport $upload = new CurlTransport('upload'),
        private BinaryTransport $download = new CurlTransport('download'),
    ) {
    }

    public function dialogs(?array $cursor = null): array
    {
        $offset = $cursor === null ? pack('V', 2134579434) : $this->peer($cursor);
        $query = pack('V4', -1594569905, $cursor === null ? 0 : 1, $cursor['date'] ?? 0, $cursor['message'] ?? 0)
            . $offset . pack('VP', 40, 0);
        $response = $this->call($query, 'messages.Dialogs');
        $entities = $this->entities($response);
        $rows = [];
        $messages = [];
        foreach ($response['messages'] ?? [] as $message) {
            $key = $this->peerKey($message['peer_id'] ?? []);
            $messages[$key . ':' . ($message['id'] ?? 0)] = $message;
        }
        $next = null;
        foreach ($response['dialogs'] ?? [] as $dialog) {
            $key = $this->peerKey($dialog['peer'] ?? []);
            if (!isset($entities[$key])) {
                continue;
            }
            $row = $entities[$key];
            $top = (int) ($dialog['top_message'] ?? 0);
            $message = $messages[$key . ':' . $top] ?? [];
            $row['unread'] = (int) ($dialog['unread_count'] ?? 0);
            $row['preview'] = $message['message'] ?? '';
            $row['last_at'] = (int) ($message['date'] ?? 0);
            $rows[$key] = $row;
            if ($top > 0 && ($message['date'] ?? 0) > 0) {
                $next = $row + ['message' => $top, 'date' => $message['date']];
            }
        }

        return ['items' => $rows, 'next' => $response['_'] === 'messages.dialogsSlice' ? $next : null];
    }

    public function contacts(): array
    {
        return $this->entities($this->call(pack('VP', 1574346258, 0), 'contacts.Contacts'));
    }

    /** Import one contact using EitaaBun's contacts.importContacts request. */
    public function addContact(string $phone, string $firstName, string $lastName = ''): bool
    {
        return !empty($this->importContact($phone, $firstName, $lastName)['imported']);
    }

    /** Resolve only an exact private user, never a name, group or channel. */
    public function contactForPhone(string $phone, bool $allowImport): ?array
    {
        $list = $this->call(pack('VP', 1574346258, 0), 'contacts.Contacts');
        if (($list['_'] ?? '') !== 'contacts.contacts') {
            throw new UnexpectedValueException('Contact list unavailable.');
        }
        $members = array_column($list['contacts'], 'user_id');
        $matches = [];
        foreach ($list['users'] as $user) {
            if (ltrim((string) ($user['phone'] ?? ''), '+') === substr($phone, 1)
                && in_array($user['id'], $members, true)) {
                $matches[] = $user;
            }
        }
        if (!$matches && $allowImport) {
            $result = $this->importContact($phone, 'مخاطب سایت', '');
            $imported = $result['imported'] ?? [];
            if (count($imported) !== 1 || $imported[0]['client_id'] !== 0) { return null; }
            foreach ($result['users'] ?? [] as $user) {
                if ($user['id'] === $imported[0]['user_id'] && (empty($user['phone'])
                    || ltrim((string) $user['phone'], '+') === substr($phone, 1))) {
                    $matches[] = $user;
                }
            }
        }
        if (count($matches) !== 1) { return null; }
        $user = $matches[0];
        if ($user['_'] !== 'user' || $user['id'] <= 0 || empty($user['access_hash'])
            || !empty($user['bot']) || !empty($user['deleted']) || !empty($user['min'])) {
            return null;
        }
        return ['type' => 'user', 'id' => $user['id'], 'hash' => $user['access_hash']];
    }

    private function importContact(string $phone, string $firstName, string $lastName): array
    {
        $phone = strtr(trim($phone), array_combine(
            preg_split('//u', '۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩', -1, PREG_SPLIT_NO_EMPTY),
            str_split('01234567890123456789')
        ));
        $phone = str_replace([' ', '-', '(', ')'], '', $phone);
        if (preg_match('/\A09[0-9]{9}\z/', $phone)) { $phone = '+98' . substr($phone, 1); }
        if (str_starts_with($phone, '00')) { $phone = '+' . substr($phone, 2); }
        if (preg_match('/\A\+?[1-9][0-9]{7,14}\z/', $phone) !== 1) {
            throw new InvalidArgumentException('شمارهٔ تلفن را با کد کشور یا به شکل 09 وارد کنید.');
        }
        $firstName = trim($firstName);
        $lastName = trim($lastName);
        if ($firstName === '' || strlen($firstName) > 200 || strlen($lastName) > 200) {
            throw new InvalidArgumentException('نام مخاطب را وارد کنید؛ نام و نام خانوادگی باید کوتاه‌تر باشند.');
        }
        $query = pack('V3', 746589157, 0x1cb5c415, 1)
            . pack('VP', -208488460, 0) . TlPacket::bytes($phone)
            . TlPacket::bytes($firstName) . TlPacket::bytes($lastName);
        $response = $this->call($query, 'contacts.ImportedContacts');
        if (!empty($response['retry_contacts'])) {
            throw new UnexpectedValueException('Eitaa requested a later retry.');
        }
        return $response;
    }

    public function resolve(string $address): array
    {
        $address = trim($address);
        if (preg_match('~\A(?:https?://(?:www\.)?eitaa\.(?:com|ir)/|@)?([A-Za-z][A-Za-z0-9_]{2,39})/?\z~i', $address, $matches) !== 1) {
            throw new InvalidArgumentException('Enter a public Eitaa address or username.');
        }

        $response = $this->call(pack('V', -113456221) . TlPacket::bytes($matches[1]), 'contacts.ResolvedPeer');
        return $this->entities($response)[$this->peerKey($response['peer'])]
            ?? throw new UnexpectedValueException('Eitaa did not return a sendable destination.');
    }

    public function history(array $peer, int $before = 0): array
    {
        $query = pack('V', 1143203525) . $this->peer($peer)
            . pack('V6P', $before, 0, 0, 30, 0, 0, 0);
        return $this->call($query, 'messages.Messages')['messages'] ?? [];
    }

    public function send(array $peer, string $text, ?int $randomId = null): void
    {
        $text = trim($text);
        if ($text === '' || strlen($text) > 16_384) {
            throw new InvalidArgumentException('Message is empty or too long.');
        }
        $id = $randomId ?? random_int(1, PHP_INT_MAX);
        $query = pack('VV', 1376532592, 0) . $this->peer($peer) . TlPacket::bytes($text) . pack('P', $id);
        $response=$this->call($query, 'Updates');
        if(($response['_']??'')==='updatesTooLong')throw new UnexpectedValueException('Eitaa send acknowledgement is ambiguous.');
    }

    public function sendPhoto(array $peer, string $name, string $image, string $caption): void
    {
        $size = strlen($image);
        if ($size === 0 || $size > 512 * 1024 || strlen($caption) > 4096) {
            throw new InvalidArgumentException('Invalid image size or caption.');
        }

        $id = random_int(1, PHP_INT_MAX);
        $parts = str_split($image, 20 * 1024);
        $wirePeer = pack('VP', match ($peer['type']) {
            'user' => 1498486562,
            'chat' => 918946202,
            'channel' => -1566230754,
        }, $peer['id']);
        foreach ($parts as $index => $part) {
            $query = pack('VPV', -1291540959, $id, $index) . TlPacket::bytes($part)
                . pack('V', 3) . $wirePeer . pack('P', $size);
            [$type, $reader] = TlPacket::response($this->exchange($query, $this->upload));
            if ($type !== -1720552011) {
                throw new UnexpectedValueException('Eitaa rejected an upload part.');
            }
            $reader->finish();
        }

        $file = pack('VPV', -181407105, $id, count($parts)) . TlPacket::bytes($name) . TlPacket::bytes('');
        $query = pack('VV', 881978281, 0) . $this->peer($peer)
            . pack('VV', 505969924, 0) . $file . TlPacket::bytes($caption) . pack('P', random_int(1, PHP_INT_MAX));
        $this->call($query, 'Updates', $this->upload);
    }

    public function download(array $media, string $thumb, int $size): string
    {
        if ($size <= 0 || $size > 2 * 1024 * 1024 || !isset($media['id'], $media['access_hash'], $media['file_reference'])) {
            throw new InvalidArgumentException('The attachment exceeds the preview size or has no file reference.');
        }

        $type = ($media['_'] ?? '') === 'photo' ? 1075322878 : -1160743548;
        $location = pack('VPP', $type, $media['id'], $media['access_hash'])
            . TlPacket::bytes($media['file_reference']) . TlPacket::bytes($thumb);
        $data = '';
        for ($offset = 0; $offset < $size; $offset += 524_288) {
            $query = pack('VV', -1319462148, 0) . $location . pack('VV', $offset, 524_288);
            $chunk = $this->call($query, 'upload.File', $this->download)['bytes'] ?? '';
            $data .= $chunk;
            if (strlen($chunk) < 524_288) {
                break;
            }
        }

        if ($data === '' || strlen($data) > 2 * 1024 * 1024) {
            throw new UnexpectedValueException('Eitaa did not return a usable attachment.');
        }
        return $data;
    }

    private function call(string $query, string $type, ?BinaryTransport $transport = null): array
    {
        return (new TlObjects())->read($this->exchange($query, $transport ?? $this->api), $type);
    }

    private function exchange(string $query, BinaryTransport $transport): string
    {
        return $transport->post(TlPacket::wrap($query, $this->session->webId, $this->session->token()));
    }

    private function peer(array $peer): string
    {
        $type = match ($peer['type'] ?? '') {
            'user' => -571955892,
            'chat' => 900291769,
            'channel' => 666680316,
            default => throw new InvalidArgumentException('Unknown Eitaa destination type.'),
        };
        return pack('VP', $type, $peer['id']) . ($peer['type'] === 'chat' ? '' : pack('P', $peer['hash']));
    }

    private function peerKey(array $peer): string
    {
        return match ($peer['_'] ?? '') {
            'peerUser' => 'user:' . $peer['user_id'],
            'peerChat' => 'chat:' . $peer['chat_id'],
            'peerChannel' => 'channel:' . $peer['channel_id'],
            default => '',
        };
    }

    private function entities(array $response): array
    {
        $peers = [];
        foreach (array_merge($response['users'] ?? [], $response['chats'] ?? []) as $entity) {
            $type = match ($entity['_']) {
                'user' => 'user',
                'chat', 'chatForbidden' => 'chat',
                'channel', 'channelForbidden' => 'channel',
                default => null,
            };
            if ($type === null || !isset($entity['id'])) {
                continue;
            }
            $name = $entity['title'] ?? trim(($entity['first_name'] ?? '') . ' ' . ($entity['last_name'] ?? ''));
            $id = $entity['id'];
            $peers[$type . ':' . $id] = [
                'type' => $type,
                'category' => $type === 'channel' && !empty($entity['megagroup']) ? 'chat' : $type,
                'id' => $id,
                'hash' => $entity['access_hash'] ?? 0,
                'name' => $name !== '' ? $name : ($entity['username'] ?? (string) $id),
                'username' => $entity['username'] ?? '',
            ];
        }
        return $peers;
    }
}
