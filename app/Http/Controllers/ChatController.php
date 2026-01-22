<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ChatController extends Controller
{
    public function sendMessage(Request $request)
    {
        $request->validate(['message' => 'required']);

        $sessionId = session()->get('chat_session_id') ?? Str::random(12);
        session(['chat_session_id' => $sessionId]);

        // Hitung urutan user untuk penomoran USER-0001
        $allUsers = DB::table('chat_messages')
            ->select('session_id', DB::raw('MIN(created_at) as first_chat'))
            ->groupBy('session_id')
            ->orderBy('first_chat', 'asc')
            ->pluck('session_id')
            ->toArray();
        
        $orderNumber = array_search($sessionId, $allUsers);
        $orderNumber = ($orderNumber === false) ? count($allUsers) + 1 : $orderNumber + 1;

        $formattedNumber = str_pad($orderNumber, 4, '0', STR_PAD_LEFT);
        $customUserName = "USER-" . $formattedNumber;

        $messageText = $request->message;

        DB::table('chat_messages')->insert([
            'session_id' => $sessionId,
            'message'    => $messageText,
            'sender'     => 'user',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $token = env('TELEGRAM_BOT_TOKEN');
        $chatId = env('TELEGRAM_CHAT_ID');
        
        // ID disembunyikan di dalam karakter transparan (Invisible Link)
        $hiddenId = "[‌](tg://user?id={$sessionId})"; 

        // PENAMBAHAN BARIS KOSONG (\n\n) UNTUK JEDA
        $textForTelegram = "📩 *Pesan Baru dari {$customUserName}*\n\n"; // Baris kosong setelah judul
        $textForTelegram .= "💬: {$messageText}{$hiddenId}";

        Http::post("https://api.telegram.org/bot{$token}/sendMessage", [
            'chat_id'    => $chatId,
            'text'       => $textForTelegram,
            'parse_mode' => 'Markdown'
        ]);

        return response()->json(['status' => 'success']);
    }

    public function getMessages()
    {
        $sessionId = session()->get('chat_session_id');
        if (!$sessionId) return response()->json([]);

        return response()->json(
            DB::table('chat_messages')
                ->where('session_id', $sessionId)
                ->orderBy('created_at', 'asc')
                ->get()
        );
    }

    public function handleWebhook(Request $request)
    {
        $callback = $request->all();
        
        if (isset($callback['message']['reply_to_message'])) {
            $replyText = $callback['message']['text'] ?? '';
            $originalMessage = $callback['message']['reply_to_message'];
            
            // Mengambil ID dari entitas link transparan (Hidden ID)
            $sessionId = null;
            if (isset($originalMessage['entities'])) {
                foreach ($originalMessage['entities'] as $entity) {
                    if ($entity['type'] == 'text_link') {
                        $url = $entity['url'];
                        $sessionId = str_replace('tg://user?id=', '', $url);
                    }
                }
            }

            if ($sessionId) {
                DB::table('chat_messages')->insert([
                    'session_id' => $sessionId,
                    'message'    => $replyText,
                    'sender'     => 'admin',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
        return response()->json(['status' => 'success']);
    }
}