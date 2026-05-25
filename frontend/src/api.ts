const API_URL = (import.meta.env.VITE_API_URL as string | undefined) ?? "http://localhost:8000";

export interface TelegramStatus {
  enabled: boolean;
  chatId: string | null;
  lastSentAt: string | null;
  sentCount: number;
  failedCount: number;
}

export interface ConnectResponse {
  shopId: number;
  chatId: string;
  enabled: boolean;
  updatedAt: string;
}

export interface OrderResponse {
  order: {
    id: number;
    shopId: number;
    number: string;
    total: string;
    customerName: string;
    createdAt: string;
  };
  notify: "sent" | "failed" | "skipped";
}

export interface ApiError {
  error: string;
  message: string;
  details?: Record<string, string>;
}

async function jsonRequest<T>(method: string, path: string, body?: unknown): Promise<T> {
  const res = await fetch(`${API_URL}${path}`, {
    method,
    headers: { "Content-Type": "application/json" },
    body: body !== undefined ? JSON.stringify(body) : undefined,
  });

  const text = await res.text();
  let parsed: unknown = null;
  if (text.length > 0) {
    try {
      parsed = JSON.parse(text);
    } catch {
      parsed = null;
    }
  }

  if (!res.ok) {
    const err = (parsed && typeof parsed === "object" ? parsed : {}) as Partial<ApiError>;
    throw new Error(err.message ?? `HTTP ${res.status}`);
  }

  return parsed as T;
}

export function getTelegramStatus(shopId: number): Promise<TelegramStatus> {
  return jsonRequest("GET", `/shops/${shopId}/telegram/status`);
}

export function connectTelegram(
  shopId: number,
  payload: { botToken: string; chatId: string; enabled: boolean },
): Promise<ConnectResponse> {
  return jsonRequest("POST", `/shops/${shopId}/telegram/connect`, payload);
}

export function createTestOrder(
  shopId: number,
  payload: { number: string; total: number; customerName: string },
): Promise<OrderResponse> {
  return jsonRequest("POST", `/shops/${shopId}/orders`, payload);
}
