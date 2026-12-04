"use client";

import { useTranslations } from "next-intl";
import type { NotificationItem } from "@/lib/notifications/types";
import { buildNotificationContent } from "./content";

export function NotificationContent({ notification }: { notification: NotificationItem }) {
  const t = useTranslations("Notifications");
  const tp = useTranslations("Projects");
  const tf = useTranslations("Finance");

  return (
    <p className="break-words text-sm text-foreground">
      {buildNotificationContent(notification, t, tp, tf)}
    </p>
  );
}
