package com.matupbx.phone;

import android.app.Notification;
import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.app.Service;
import android.content.Intent;
import android.content.pm.ServiceInfo;
import android.os.Build;
import android.os.IBinder;

/**
 * Servico em primeiro plano que mantem o processo vivo para o nucleo
 * Linphone continuar iterando (registros/qualify/chamadas) com o app
 * em segundo plano. Sem ele o Android congela o processo e o registro
 * cai (contatos Unreachable no Asterisk a cada ~60s).
 */
public class CallKeepAliveService extends Service {

    private static final String CHANNEL = "matupbx_linha";
    private static final int NOTIF_ID = 4211;

    @Override
    public void onCreate() {
        super.onCreate();
        try { initForeground(); } catch (Exception e) { stopSelf(); }
    }

    private void initForeground() {
        NotificationManager nm = getSystemService(NotificationManager.class);
        if (nm != null) {
            nm.createNotificationChannel(new NotificationChannel(
                    CHANNEL, "MSoftPhone", NotificationManager.IMPORTANCE_MIN));
        }
        Notification notif = new Notification.Builder(this, CHANNEL)
                .setContentTitle("MSoftPhone")
                .setContentText("")
                .setShowWhen(false)
                .setSmallIcon(android.R.drawable.stat_sys_phone_call)
                .setOngoing(true)
                .build();
        try {
            if (Build.VERSION.SDK_INT >= 29) {
                startForeground(NOTIF_ID, notif, ServiceInfo.FOREGROUND_SERVICE_TYPE_DATA_SYNC);
            } else {
                startForeground(NOTIF_ID, notif);
            }
        } catch (Exception e) {
            stopSelf();
        }
    }

    @Override
    public int onStartCommand(Intent intent, int flags, int startId) {
        return START_STICKY;
    }

    @Override
    public IBinder onBind(Intent intent) {
        return null;
    }
}
