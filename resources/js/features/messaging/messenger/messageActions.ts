import { api } from '@/shared/lib/api'
import type { ChatMessage, ConversationSummary, SearchHit } from './types'

/**
 * کار روی پیامِ موجود (مرحلهٔ ۶ · فاز ۱۴) — فقط تماس با API.
 *
 * هر کار پیامِ به‌روزشده را برمی‌گرداند تا فهرست همان را جایگزین کند؛ قاعده‌ها
 * (پنجره‌ی ویرایش، «فقط پیامِ خود»، پنهان‌بودن) همه سمتِ سرورند.
 */

const base = (conversationId: number) => `/messenger/conversations/${conversationId}`

type MessageReply = Promise<{ message: ChatMessage }>

export const messageActions = {
  edit: (conversationId: number, id: number, body: string): MessageReply =>
    api(`${base(conversationId)}/messages/${id}`, { method: 'PATCH', body: { body } }),

  remove: (conversationId: number, id: number): MessageReply =>
    api(`${base(conversationId)}/messages/${id}`, { method: 'DELETE' }),

  react: (conversationId: number, id: number, emoji: string): MessageReply =>
    api(`${base(conversationId)}/messages/${id}/reactions`, { method: 'POST', body: { emoji } }),

  pin: (
    conversationId: number,
    id: number | null,
    pinned = true,
  ): Promise<{ pinned: ChatMessage | null; pins: ChatMessage[] }> =>
    api(`${base(conversationId)}/pin`, { method: 'POST', body: { message_id: id, pinned } }),

  // هدایت (۱۰/۱۰): مقصد در نشانی، مبدأ با شناسه
  forward: (targetId: number, id: number, clientId: string): MessageReply =>
    api(`${base(targetId)}/forward`, {
      method: 'POST',
      body: { message_id: id, client_id: clientId },
    }),

  // «جزئیات ۶»، بندِ ۲: چند پیام با هم، کلِ تاریخچه، خودِ گروه، بالای فهرست، و گفت‌وگوی خصوصی با نویسنده
  forwardMany: (
    targetId: number,
    ids: number[],
    clientId: string,
  ): Promise<{ messages: ChatMessage[] }> =>
    api(`${base(targetId)}/forward`, {
      method: 'POST',
      body: { message_ids: ids, client_id: clientId },
    }),

  removeMany: (conversationId: number, ids: number[]): Promise<{ messages: ChatMessage[] }> =>
    api(`${base(conversationId)}/messages/delete`, {
      method: 'POST',
      body: { message_ids: ids },
    }),

  clear: (conversationId: number): Promise<{ message: string; cleared: number }> =>
    api(`${base(conversationId)}/messages`, { method: 'DELETE' }),

  dissolve: (conversationId: number): Promise<{ message: string }> =>
    api(base(conversationId), { method: 'DELETE' }),

  keepOnTop: (conversationId: number, top: boolean): Promise<{ top: boolean }> =>
    api(`${base(conversationId)}/top`, { method: 'POST', body: { top } }),

  openPrivate: (
    conversationId: number,
    id: number,
  ): Promise<{ conversation: ConversationSummary }> =>
    api(`${base(conversationId)}/messages/${id}/private`, { method: 'POST' }),

  // ناظرِ گروه — فقط مدیر
  moderator: (
    conversationId: number,
    userId: number,
    moderator: boolean,
  ): Promise<{ moderators: number[] }> =>
    api(`${base(conversationId)}/moderators`, {
      method: 'POST',
      body: { user_id: userId, moderator },
    }),

  search: (
    conversationId: number,
    query: string,
    signal?: AbortSignal,
  ): Promise<{ results: SearchHit[]; message?: string }> =>
    api(`${base(conversationId)}/search?q=${encodeURIComponent(query)}`, { signal }),
}
