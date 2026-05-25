import { useCallback, useEffect, useState } from "react";
import {
  connectTelegram,
  createTestOrder,
  getTelegramStatus,
  type TelegramStatus,
} from "../api";

interface Props {
  shopId: number;
}

type Banner = { kind: "ok" | "err"; text: string } | null;

export function TelegramPage({ shopId }: Props) {
  const [botToken, setBotToken] = useState("");
  const [chatId, setChatId] = useState("");
  const [enabled, setEnabled] = useState(true);
  const [status, setStatus] = useState<TelegramStatus | null>(null);
  const [saving, setSaving] = useState(false);
  const [creating, setCreating] = useState(false);
  const [banner, setBanner] = useState<Banner>(null);
  const [loadError, setLoadError] = useState<string | null>(null);

  const refreshStatus = useCallback(async () => {
    try {
      const next = await getTelegramStatus(shopId);
      setStatus(next);
      setLoadError(null);
    } catch (e) {
      setLoadError(e instanceof Error ? e.message : "Failed to load status");
    }
  }, [shopId]);

  useEffect(() => {
    void refreshStatus();
  }, [refreshStatus]);

  const onSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setBanner(null);
    setSaving(true);
    try {
      const r = await connectTelegram(shopId, { botToken, chatId, enabled });
      setBanner({ kind: "ok", text: `Сохранено. chatId: ${r.chatId}` });
      await refreshStatus();
    } catch (e) {
      setBanner({ kind: "err", text: e instanceof Error ? e.message : "Ошибка сохранения" });
    } finally {
      setSaving(false);
    }
  };

  const onSendTestOrder = async () => {
    setBanner(null);
    setCreating(true);
    try {
      const suffix = Math.floor(1000 + Math.random() * 9000);
      const r = await createTestOrder(shopId, {
        number: `TEST-${suffix}`,
        total: 1990,
        customerName: "Тест",
      });
      setBanner({
        kind: r.notify === "failed" ? "err" : "ok",
        text: `Заказ #${r.order.id} (${r.order.number}) — уведомление: ${r.notify}`,
      });
      await refreshStatus();
    } catch (e) {
      setBanner({ kind: "err", text: e instanceof Error ? e.message : "Ошибка создания заказа" });
    } finally {
      setCreating(false);
    }
  };

  return (
    <div className="page">
      <header className="page__header">
        <h1>Telegram-интеграция</h1>
        <p className="page__subtitle">Магазин #{shopId} · Posiflora Growth MVP</p>
      </header>

      {banner && (
        <div className={`banner banner--${banner.kind}`} role="status">
          {banner.text}
        </div>
      )}
      {loadError && <div className="banner banner--err">{loadError}</div>}

      <section className="card">
        <h2>Подключение</h2>
        <form onSubmit={onSubmit} className="form">
          <label className="form__row">
            <span>Bot Token</span>
            <input
              type="text"
              value={botToken}
              onChange={(e) => setBotToken(e.target.value)}
              placeholder="123456:ABC-DEF..."
              required
              autoComplete="off"
              spellCheck={false}
            />
          </label>

          <label className="form__row">
            <span>Chat ID</span>
            <input
              type="text"
              value={chatId}
              onChange={(e) => setChatId(e.target.value)}
              placeholder="987654321"
              required
              autoComplete="off"
              spellCheck={false}
            />
          </label>

          <label className="form__row form__row--inline">
            <input
              type="checkbox"
              checked={enabled}
              onChange={(e) => setEnabled(e.target.checked)}
            />
            <span>Включено</span>
          </label>

          <button type="submit" className="btn btn--primary" disabled={saving}>
            {saving ? "Сохранение…" : "Сохранить"}
          </button>
        </form>
      </section>

      <section className="card">
        <h2>Статус</h2>
        {status ? (
          <dl className="status">
            <dt>Включено</dt>
            <dd>{status.enabled ? "Да" : "Нет"}</dd>

            <dt>Chat ID</dt>
            <dd>{status.chatId ?? "—"}</dd>

            <dt>Последняя отправка</dt>
            <dd>{status.lastSentAt ? new Date(status.lastSentAt).toLocaleString() : "—"}</dd>

            <dt>Отправлено за 7 дней</dt>
            <dd>{status.sentCount}</dd>

            <dt>Ошибок за 7 дней</dt>
            <dd>{status.failedCount}</dd>
          </dl>
        ) : (
          <p>Загрузка…</p>
        )}
        <button
          type="button"
          className="btn"
          onClick={onSendTestOrder}
          disabled={creating}
        >
          {creating ? "Создание…" : "Отправить тестовый заказ"}
        </button>
      </section>

      <section className="card card--hint">
        <h2>Как узнать chat_id</h2>
        <ol>
          <li>
            Создайте бота через <code>@BotFather</code> и получите <code>bot_token</code>.
          </li>
          <li>
            Напишите вашему боту любое сообщение или добавьте его в группу/канал и напишите туда.
          </li>
          <li>
            Откройте в браузере{" "}
            <code>https://api.telegram.org/bot&lt;TOKEN&gt;/getUpdates</code> — chat.id будет
            в ответе.
          </li>
          <li>
            Для канала используйте имя <code>@channel_name</code> или числовой id (отрицательный).
          </li>
        </ol>
      </section>
    </div>
  );
}
