package com.matupbx.phone;

import android.app.Notification;
import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.app.PendingIntent;
import android.content.Intent;

import com.google.firebase.messaging.FirebaseMessagingService;
import com.google.firebase.messaging.RemoteMessage;

import java.util.Map;

/**
 * Push de chamada recebida (FCM data message, prioridade alta).
 * Disparado pelo push_watcher.php do MatuPBX quando uma chamada ao
 * ramal começa. Acorda o app, posta a notificacao de chamada e tenta
 * trazer o MainActivity para a frente (o LINPHONE volta a registrar).
 */
public class PushMessagingService extends FirebaseMessagingService {

    @Override
    public void onMessageReceived(RemoteMessage message) {
        Map<String, String> data = message.getData();
        String caller = data.containsKey("caller") ? data.get("caller") : "";
        try {
            NotificationManager nm = getSystemService(NotificationManager.class);
            if (nm != null) {
                nm.createNotificationChannel(new NotificationChannel(
                        "matupbx_incoming", "Chamadas recebidas", NotificationManager.IMPORTANCE_HIGH));
                Intent front = new Intent(this, MainActivity.class);
                front.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_CLEAR_TOP
                        | Intent.FLAG_ACTIVITY_SINGLE_TOP);
                front.putExtra("push_caller", caller);
                PendingIntent pi = PendingIntent.getActivity(this, 4213, front,
                        PendingIntent.FLAG_UPDATE_CURRENT | PendingIntent.FLAG_IMMUTABLE);
                Notification notif = new Notification.Builder(this, "matupbx_incoming")
                        .setContentTitle("MSoftPhone - chamada recebida")
                        .setContentText(caller.isEmpty() ? "Toque para atender" : "De: " + caller)
                        .setSmallIcon(android.R.drawable.stat_sys_phone_call)
                        .setCategory(Notification.CATEGORY_CALL)
                        .setVisibility(Notification.VISIBILITY_PUBLIC)
                        .setContentIntent(pi)
                        .setFullScreenIntent(pi, true)
                        .setOngoing(true)
                        .build();
                nm.notify(4213, notif);
            }
        } catch (Exception ignored) { }
        try {
            Intent front = new Intent(this, MainActivity.class);
            front.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_CLEAR_TOP
                    | Intent.FLAG_ACTIVITY_SINGLE_TOP);
            startActivity(front);
        } catch (Exception ignored) { }
    }

    @Override
    public void onNewToken(String token) {
        super.onNewToken(token);
        try {
            getSharedPreferences("matupbx", MODE_PRIVATE).edit()
                    .putString("fcm_token", token).apply();
        } catch (Exception ignored) { }
    }
}
