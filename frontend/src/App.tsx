import { TelegramPage } from "./pages/TelegramPage";
import "./App.css";

function parseShopId(pathname: string): number {
  const match = pathname.match(/\/shops\/(\d+)\//);
  if (match) {
    return parseInt(match[1], 10);
  }
  return 1;
}

export default function App() {
  const shopId = parseShopId(window.location.pathname);
  return <TelegramPage shopId={shopId} />;
}
