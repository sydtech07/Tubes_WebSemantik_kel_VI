// Dijalankan otomatis oleh image mongo saat volume masih kosong.
// Koleksi untuk chatbot rekomendasi CINÉLOG.
//
// chat_sessions : reserved conversation metadata collection; not currently read/written by ChatbotService.
// chat_messages : { session_hash (SHA-256 Laravel session ID), conversation_id (UUID), user, assistant, created_at }
//   - conversation_id memisahkan percakapan baru tanpa menghapus histori sebelumnya.
//   - created_at HARUS bertipe Date agar TTL berfungsi.

const chat = db.getSiblingDB('cinelog_chat')

chat.createCollection('chat_sessions')
chat.createCollection('chat_messages')

chat.chat_sessions.createIndex({ user_id: 1, updated_at: -1 })
chat.chat_messages.createIndex(
  {
    session_hash: 1,
    conversation_id: 1,
    created_at: 1,
  },
  {
    name: 'session_conversation_created_at',
  },
)

// Pesan otomatis dihapus setelah 90 hari.
chat.chat_messages.createIndex({ created_at: 1 }, { expireAfterSeconds: 60 * 60 * 24 * 90 })
