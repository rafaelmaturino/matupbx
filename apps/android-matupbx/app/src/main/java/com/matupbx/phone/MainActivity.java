package com.matupbx.phone;

import android.Manifest;
import android.app.Activity;
import android.app.Notification;
import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.app.PendingIntent;
import android.content.Intent;
import android.content.SharedPreferences;
import android.content.pm.PackageManager;
import android.graphics.Color;
import android.graphics.drawable.Drawable;
import android.graphics.drawable.GradientDrawable;
import android.graphics.drawable.RippleDrawable;
import android.os.Build;
import android.os.Bundle;
import android.os.Handler;
import android.os.Looper;
import android.provider.Settings;
import android.media.Ringtone;
import android.media.RingtoneManager;
import android.text.InputType;
import android.text.SpannableString;
import android.text.Spanned;
import android.text.style.RelativeSizeSpan;
import android.view.Gravity;
import android.view.View;
import android.view.ViewGroup;
import android.widget.ArrayAdapter;
import android.widget.Button;
import android.widget.CheckBox;
import android.widget.EditText;
import android.widget.GridLayout;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.Spinner;
import android.widget.TextView;

import org.linphone.core.Account;
import org.linphone.core.AccountParams;
import org.linphone.core.AudioDevice;
import org.linphone.core.Address;
import org.linphone.core.AuthInfo;
import org.linphone.core.Call;
import org.linphone.core.Core;
import org.linphone.core.CoreListener;
import org.linphone.core.Factory;
import org.linphone.core.TransportType;

import java.text.SimpleDateFormat;
import java.util.ArrayList;
import java.util.Date;
import java.util.Locale;

/**
 * MatuPBX Android — ramal SIP (Linphone SDK) para o PABX MatuPBX/Asterisk.
 * UI estilo discador Android: teclado numerico circular, historico de
 * chamadas (CallLog do SDK) e tema escuro com cards arredondados.
 * NOTA v1: foreground apenas (sem push/FCM) — ver README do projeto.
 */
public class MainActivity extends Activity {

    private static final int BG = Color.parseColor("#0f1115");
    private static final int CARD = Color.parseColor("#1b1f27");
    private static final int FIELD = Color.parseColor("#12151c");
    private static final int STROKE = Color.parseColor("#39415a");
    private static final int TXT = Color.parseColor("#e8eaed");
    private static final int MUTED = Color.parseColor("#9aa3b2");
    private static final int RED = Color.parseColor("#d92b2b");
    private static final int GREEN = Color.parseColor("#2ea043");
    private static final int AMBER = Color.parseColor("#e3a008");

    private static Core sharedCore;
    private static boolean iterateRunning = false;
    private static Handler sharedHandler;
    private Core core;
    private Account account;
    private final Handler handler = new Handler(Looper.getMainLooper());
    private Runnable iterateRunnable;

    private TextView statusView;
    private TextView dotView;
    private static final String TAILSCALE_HOST = "matupbx.example.ts.net";
    private EditText serverInput;
    private CheckBox tsCheck;
    private volatile boolean regOk = false;
    private volatile org.linphone.core.RegistrationState lastRegState;
    private Button unregBtn;
    private EditText extInput;
    private EditText passInput;
    private EditText destInput;
    private Spinner transportSpinner;
    private Button answerBtn;
    private Button speakerBtn;
    private Button transferBtn;
    private EditText transferInput;
    private LinearLayout transferRow;
    private org.linphone.core.Call heldCall;
    private org.linphone.core.Call attendedCall;
    private TextView fsiBtn;
    private TextView batteryBtn;
    private LinearLayout configCard;
    private LinearLayout dialCard;
    private LinearLayout dtmfCard;
    private Button muteBtn;
    private Button holdBtn;
    private TextView histTitleView;
    private LinearLayout contactsBox;
    private TextView timerView;
    private long callStartMs = 0;
    private Runnable timerRunnable;
    private LinearLayout historyBox;
    private LinearLayout callControls;

    private CoreListener listener;
    private Ringtone ringtone;
    private boolean keepAliveStarted = false;

    private int dp(float v) {
        return (int) (v * getResources().getDisplayMetrics().density + 0.5f);
    }

    private GradientDrawable rounded(int color, float radiusDp) {
        GradientDrawable g = new GradientDrawable();
        g.setShape(GradientDrawable.RECTANGLE);
        g.setColor(color);
        g.setCornerRadius(dp(radiusDp));
        g.setStroke(dp(1), STROKE);
        return g;
    }

    private RippleDrawable circleRipple(int color) {
        GradientDrawable oval = new GradientDrawable();
        oval.setShape(GradientDrawable.OVAL);
        oval.setColor(color);
        return new RippleDrawable(android.content.res.ColorStateList.valueOf(0x33ffffff), oval, null);
    }

    private LinearLayout card() {
        LinearLayout l = new LinearLayout(this);
        l.setOrientation(LinearLayout.VERTICAL);
        l.setBackground(rounded(CARD, 18));
        l.setPadding(dp(16), dp(16), dp(16), dp(16));
        l.setElevation(dp(6));
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        lp.setMargins(0, 0, 0, dp(16));
        l.setLayoutParams(lp);
        return l;
    }

    private EditText field(String hint) {
        EditText e = new EditText(this);
        e.setHint(hint);
        e.setHintTextColor(MUTED);
        e.setTextColor(TXT);
        e.setSingleLine(true);
        e.setBackground(rounded(FIELD, 12));
        e.setPadding(dp(14), dp(12), dp(14), dp(12));
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        lp.setMargins(0, 0, 0, dp(10));
        e.setLayoutParams(lp);
        return e;
    }

    private Button pillButton(String text, int color) {
        Button b = new Button(this);
        b.setText(text);
        b.setTextColor(Color.WHITE);
        b.setAllCaps(false);
        b.setTextSize(16);
        GradientDrawable g = rounded(color, 26);
        g.setStroke(0, color);
        b.setBackground(g);
        b.setElevation(dp(4));
        return b;
    }

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        buildUi();
        requestAudioPermissions();
        initLinphone();
    }

    private void buildUi() {
        ScrollView scroll = new ScrollView(this);
        scroll.setBackgroundColor(BG);
        LinearLayout root = new LinearLayout(this);
        root.setOrientation(LinearLayout.VERTICAL);
        root.setPadding(dp(16), dp(16), dp(16), dp(24));
        scroll.addView(root);

        LinearLayout header = new LinearLayout(this);
        header.setGravity(Gravity.CENTER_VERTICAL);
        LinearLayout titles = new LinearLayout(this);
        titles.setOrientation(LinearLayout.VERTICAL);
        titles.setLayoutParams(new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1f));
        TextView title = new TextView(this);
        title.setText("MSoftPhone");
        title.setTextSize(24);
        title.setTypeface(null, android.graphics.Typeface.BOLD);
        title.setTextColor(TXT);
        titles.addView(title);
        TextView subtitle = new TextView(this);
        subtitle.setText("Telefone IP");
        subtitle.setTextColor(MUTED);
        subtitle.setTextSize(13);
        titles.addView(subtitle);
        header.addView(titles);
        TextView settingsBtn = new TextView(this);
        settingsBtn.setText("⚙");
        settingsBtn.setTextSize(24);
        settingsBtn.setTextColor(TXT);
        settingsBtn.setGravity(Gravity.CENTER);
        settingsBtn.setBackground(rounded(CARD, 14));
        settingsBtn.setElevation(dp(4));
        settingsBtn.setContentDescription("Configurações");
        settingsBtn.setLayoutParams(new LinearLayout.LayoutParams(dp(48), dp(48)));
        settingsBtn.setOnClickListener(v -> {
            int vis = configCard.getVisibility() == View.VISIBLE ? View.GONE : View.VISIBLE;
            configCard.setVisibility(vis);
            if (vis == View.VISIBLE) scroll.scrollTo(0, 0);
        });
        header.addView(settingsBtn);
        root.addView(header);

        // Status visivel sempre; configuracao/registro atras do icone ⚙
        LinearLayout statusRow = new LinearLayout(this);
        statusRow.setGravity(Gravity.CENTER_VERTICAL);
        dotView = new TextView(this);
        dotView.setText("●");
        dotView.setTextColor(RED);
        dotView.setTextSize(18);
        statusRow.addView(dotView);
        statusView = new TextView(this);
        statusView.setText("Iniciando…");
        statusView.setTextColor(TXT);
        statusView.setPadding(dp(8), 0, 0, 0);
        statusRow.addView(statusView);
        LinearLayout.LayoutParams srLp = new LinearLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        srLp.setMargins(0, dp(10), 0, dp(12));
        statusRow.setLayoutParams(srLp);
        root.addView(statusRow);
        timerView = new TextView(this);
        timerView.setText("00:00");
        timerView.setTextSize(28);
        timerView.setTypeface(null, android.graphics.Typeface.BOLD);
        timerView.setTextColor(TXT);
        timerView.setGravity(Gravity.CENTER);
        timerView.setVisibility(View.GONE);
        LinearLayout.LayoutParams timerLp = new LinearLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        timerLp.setMargins(0, 0, 0, dp(12));
        timerView.setLayoutParams(timerLp);
        root.addView(timerView);
        LinearLayout cfg = card();
        configCard = cfg;
        cfg.setVisibility(View.GONE);

        serverInput = field("Servidor (IP ou nome, ex.: 192.168.0.10)");
        extInput = field("Ramal (ex.: 5503)");
        passInput = field("Senha SIP");
        passInput.setInputType(InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_PASSWORD);

        transportSpinner = new Spinner(this);
        transportSpinner.setBackground(rounded(FIELD, 12));
        transportSpinner.setPadding(dp(10), dp(8), dp(10), dp(8));
        transportSpinner.setAdapter(new ArrayAdapter<>(this,
                android.R.layout.simple_spinner_dropdown_item,
                new String[]{"Udp", "Tcp", "Tls"}));
        LinearLayout.LayoutParams tsp = new LinearLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        tsp.setMargins(0, 0, 0, dp(10));
        transportSpinner.setLayoutParams(tsp);

        tsCheck = new CheckBox(this);
        tsCheck.setText("Registrar via Tailscale");
        tsCheck.setTextColor(TXT);
        tsCheck.setTextSize(15);
        try {
            tsCheck.setButtonTintList(android.content.res.ColorStateList.valueOf(RED));
        } catch (Exception ignored) { }
        LinearLayout.LayoutParams tclp = new LinearLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        tclp.setMargins(0, 0, 0, dp(10));
        tsCheck.setLayoutParams(tclp);
        tsCheck.setOnCheckedChangeListener((buttonView, isChecked) -> applyTailscaleMode(isChecked));

        TextView tsHint = new TextView(this);
        tsHint.setText("Usa o nome direto da rede Tailscale (matupbx.example.ts.net). Requer o app Tailscale conectado no aparelho.");
        tsHint.setTextColor(MUTED);
        tsHint.setTextSize(12);
        LinearLayout.LayoutParams thlp = new LinearLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        thlp.setMargins(0, 0, 0, dp(10));
        tsHint.setLayoutParams(thlp);

        SharedPreferences prefs = getSharedPreferences("matupbx", MODE_PRIVATE);
        boolean migratedFromEmbedded = false;
        serverInput.setText(prefs.getString("server", "192.168.0.10"));
        // Migracao: quem estava no modo embutido volta para o servidor manual.
        if ("127.0.0.1:5063".equals(serverInput.getText().toString().trim())) {
            String manual0 = prefs.getString("serverManualEmu", "");
            if (manual0.isEmpty() || "127.0.0.1:5063".equals(manual0)) {
                manual0 = prefs.getString("serverManual", "192.168.0.10");
            }
            serverInput.setText(manual0);
            migratedFromEmbedded = true;
            prefs.edit().remove("viaEmbutido").remove("embAuthKey")
                    .remove("embControlURL").remove("serverManualEmu").apply();
        }
        extInput.setText(prefs.getString("ext", ""));
        passInput.setText(prefs.getString("pass", ""));
        String t = prefs.getString("transport", "Udp");
        for (int i = 0; i < transportSpinner.getCount(); i++) {
            if (t.equals(transportSpinner.getItemAtPosition(i).toString())) {
                transportSpinner.setSelection(i);
            }
        }
        boolean viaTs = prefs.getBoolean("viaTailscale", false);
        tsCheck.setChecked(viaTs);
        if (viaTs) {
            String cur = serverInput.getText().toString();
            if (!TAILSCALE_HOST.equals(cur)) {
                prefs.edit().putString("serverManual", cur).apply();
            }
            serverInput.setText(TAILSCALE_HOST);
            serverInput.setEnabled(false);
        }

        Button registerBtn = pillButton("Registrar", RED);
        registerBtn.setOnClickListener(v -> {
            if (regOk) {
                String quem = extInput.getText().toString().trim() + "@"
                        + serverInput.getText().toString().trim();
                statusView.setText("Já registrado (" + quem + ")");
                android.widget.Toast.makeText(MainActivity.this,
                        "Já está registrado", android.widget.Toast.LENGTH_SHORT).show();
            } else {
                registerAccount();
            }
        });
        unregBtn = pillButton("Desregistrar", Color.parseColor("#39415a"));
        unregBtn.setVisibility(regOk ? View.VISIBLE : View.GONE);
        unregBtn.setOnClickListener(v -> unregisterAccount());

        fsiBtn = new TextView(this);
        fsiBtn.setText("Permitir tela cheia nas chamadas recebidas");
        fsiBtn.setTextColor(AMBER);
        fsiBtn.setPadding(0, dp(10), 0, 0);
        fsiBtn.setVisibility(View.GONE);
        batteryBtn = new TextView(this);
        batteryBtn.setText("Permitir uso em segundo plano (bateria)");
        batteryBtn.setTextColor(AMBER);
        batteryBtn.setPadding(0, dp(10), 0, 0);
        batteryBtn.setVisibility(View.GONE);
        batteryBtn.setOnClickListener(v -> {
            boolean opened = false;
            try {
                android.content.Intent i = new android.content.Intent(
                        android.provider.Settings.ACTION_REQUEST_IGNORE_BATTERY_OPTIMIZATIONS);
                i.setData(android.net.Uri.parse("package:" + getPackageName()));
                startActivity(i);
                opened = true;
            } catch (Exception e) {
                try {
                    startActivity(new android.content.Intent(android.provider.Settings.ACTION_IGNORE_BATTERY_OPTIMIZATION_SETTINGS));
                    opened = true;
                } catch (Exception ignored) { }
            }
            if (!opened) {
                android.widget.Toast.makeText(MainActivity.this,
                        "Abra Ajustes > Apps > MSoftPhone > Bateria > Sem restricoes",
                        android.widget.Toast.LENGTH_LONG).show();
            }
        });
        fsiBtn.setOnClickListener(v -> {
            try {
                android.content.Intent i = new android.content.Intent(Settings.ACTION_MANAGE_APP_USE_FULL_SCREEN_INTENT);
                i.setData(android.net.Uri.parse("package:" + getPackageName()));
                startActivity(i);
            } catch (Exception ignored) { }
        });

        cfg.addView(serverInput);
        cfg.addView(transportSpinner);
        cfg.addView(extInput);
        cfg.addView(passInput);
        cfg.addView(tsCheck);
        cfg.addView(tsHint);
        cfg.addView(registerBtn);
        cfg.addView(unregBtn);
        cfg.addView(fsiBtn);
        cfg.addView(batteryBtn);
        root.addView(cfg);

        // Controles de chamada (visivel ao tocar/ser tocado)
        callControls = new LinearLayout(this);
        callControls.setOrientation(LinearLayout.HORIZONTAL);
        callControls.setGravity(Gravity.CENTER);
        answerBtn = pillButton("Atender", GREEN);
        answerBtn.setEnabled(false);
        answerBtn.setVisibility(View.GONE);
        answerBtn.setOnClickListener(v -> {
            if (core != null && core.getCurrentCall() != null) core.getCurrentCall().accept();
        });
        speakerBtn = pillButton("Viva-voz", Color.parseColor("#39415a"));
        speakerBtn.setTextSize(13);
        speakerBtn.setVisibility(View.GONE);
        speakerBtn.setOnClickListener(v -> toggleSpeaker());
        muteBtn = pillButton("Mudo", Color.parseColor("#39415a"));
        muteBtn.setTextSize(13);
        muteBtn.setVisibility(View.GONE);
        muteBtn.setOnClickListener(v -> toggleMute());
        holdBtn = pillButton("Pausa", Color.parseColor("#39415a"));
        holdBtn.setTextSize(13);
        holdBtn.setVisibility(View.GONE);
        holdBtn.setOnClickListener(v -> toggleHold());
        Button hangupBtn = pillButton("Desligar", RED);
        hangupBtn.setOnClickListener(v -> {
            if (core != null) {
                if (core.getCurrentCall() != null) core.getCurrentCall().terminate();
                else core.terminateAllCalls();
            }
        });
        LinearLayout.LayoutParams ab = new LinearLayout.LayoutParams(0, dp(52), 1f);
        ab.setMargins(0, 0, dp(8), 0);
        answerBtn.setLayoutParams(ab);
        LinearLayout.LayoutParams hb = new LinearLayout.LayoutParams(0, dp(52), 1f);
        hangupBtn.setLayoutParams(hb);
        LinearLayout.LayoutParams sb = new LinearLayout.LayoutParams(0, dp(52), 1f);
        sb.setMargins(0, 0, dp(8), 0);
        speakerBtn.setLayoutParams(sb);
        LinearLayout.LayoutParams mb = new LinearLayout.LayoutParams(0, dp(52), 1f);
        mb.setMargins(0, 0, dp(8), 0);
        muteBtn.setLayoutParams(mb);
        LinearLayout.LayoutParams pb = new LinearLayout.LayoutParams(0, dp(52), 1f);
        pb.setMargins(0, 0, dp(8), 0);
        holdBtn.setLayoutParams(pb);
        callControls.addView(answerBtn);
        callControls.addView(speakerBtn);
        callControls.addView(muteBtn);
        callControls.addView(holdBtn);
        callControls.addView(hangupBtn);
        callControls.setVisibility(View.GONE);
        root.addView(callControls);

        transferRow = new LinearLayout(this);
        transferRow.setOrientation(LinearLayout.HORIZONTAL);
        transferRow.setVisibility(View.GONE);
        transferInput = field("Transferir para (ramal/numero)");
        LinearLayout.LayoutParams tif = new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1f);
        tif.setMargins(0, 0, dp(8), 0);
        transferInput.setLayoutParams(tif);
        transferRow.addView(transferInput);
        Button newCallBtn = pillButton("Nova chamada", Color.parseColor("#39415a"));
        newCallBtn.setTextSize(13);
        newCallBtn.setOnClickListener(v -> startAttendedCall());
        LinearLayout.LayoutParams ncb = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.WRAP_CONTENT, dp(52));
        ncb.setMargins(0, 0, dp(8), 0);
        newCallBtn.setLayoutParams(ncb);
        transferRow.addView(newCallBtn);
        transferBtn = pillButton("Transferir", RED);
        transferBtn.setTextSize(13);
        transferBtn.setLayoutParams(new LinearLayout.LayoutParams(ViewGroup.LayoutParams.WRAP_CONTENT, dp(52)));
        transferBtn.setOnClickListener(v -> toggleTransfer());
        transferRow.addView(transferBtn);
        LinearLayout.LayoutParams trLp = new LinearLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        trLp.setMargins(0, dp(10), 0, dp(12));
        transferRow.setLayoutParams(trLp);
        root.addView(transferRow);

        // Card do discador (oculto durante a chamada, como no discador do Android)
        LinearLayout dial = card();
        dialCard = dial;
        destInput = field("Número");
        destInput.setTextSize(22);
        destInput.setGravity(Gravity.CENTER);
        destInput.setInputType(InputType.TYPE_CLASS_PHONE);
        dial.addView(destInput);

        GridLayout grid = new GridLayout(this);
        grid.setColumnCount(3);
        grid.setLayoutParams(new LinearLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT));
        grid.setAlignmentMode(GridLayout.ALIGN_MARGINS);
        String[][] keys = {
                {"1", ""}, {"2", "ABC"}, {"3", "DEF"},
                {"4", "GHI"}, {"5", "JKL"}, {"6", "MNO"},
                {"7", "PQRS"}, {"8", "TUV"}, {"9", "WXYZ"},
                {"*", ""}, {"0", "+"}, {"back", ""},
        };
        for (int idx = 0; idx < keys.length; idx++) {
            grid.addView(dialKey(keys[idx][0], keys[idx][1], idx / 3, idx % 3));
        }
        dial.addView(grid);

        Button callBtn = new Button(this);
        callBtn.setText("📞");
        callBtn.setTextSize(26);
        callBtn.setBackground(circleRipple(GREEN));
        callBtn.setElevation(dp(6));
        LinearLayout.LayoutParams cb = new LinearLayout.LayoutParams(dp(68), dp(68));
        cb.gravity = Gravity.CENTER_HORIZONTAL;
        cb.setMargins(0, dp(14), 0, 0);
        callBtn.setLayoutParams(cb);
        callBtn.setOnClickListener(v -> startCall());
        dial.addView(callBtn);
        root.addView(dial);

        dtmfCard = card();
        TextView dtmfTitle = new TextView(this);
        dtmfTitle.setText("Teclado");
        dtmfTitle.setTextColor(MUTED);
        dtmfTitle.setTextSize(13);
        dtmfCard.addView(dtmfTitle);
        LinearLayout dtmfBox = new LinearLayout(this);
        dtmfBox.setOrientation(LinearLayout.VERTICAL);
        dtmfBox.setLayoutParams(new LinearLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT));
        String[] dtmfKeys = {"1", "2", "3", "4", "5", "6", "7", "8", "9", "*", "0", "#"};
        for (int r = 0; r < 4; r++) {
            LinearLayout krow = new LinearLayout(this);
            krow.setOrientation(LinearLayout.HORIZONTAL);
            krow.setLayoutParams(new LinearLayout.LayoutParams(
                    ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT));
            for (int ci = 0; ci < 3; ci++) {
                final String d = dtmfKeys[r * 3 + ci];
                Button kb = new Button(this);
                kb.setText(d);
                kb.setTextSize(20);
                kb.setTextColor(TXT);
                kb.setBackground(circleRipple(Color.parseColor("#232936")));
                LinearLayout.LayoutParams klp =
                        new LinearLayout.LayoutParams(0, dp(64), 1f);
                klp.setMargins(dp(6), dp(5), dp(6), dp(5));
                kb.setLayoutParams(klp);
                kb.setOnClickListener(v -> sendDtmf(d.charAt(0)));
                krow.addView(kb);
            }
            dtmfBox.addView(krow);
        }
        dtmfCard.addView(dtmfBox);
        dtmfCard.setVisibility(View.GONE);
        root.addView(dtmfCard);

        // Card de historico
        LinearLayout hist = card();
        LinearLayout histHeader = new LinearLayout(this);
        TextView histTitle = new TextView(this);
        histTitleView = histTitle;
        histTitle.setText("Recentes");
        histTitle.setTextSize(18);
        histTitle.setTypeface(null, android.graphics.Typeface.BOLD);
        histTitle.setTextColor(TXT);
        histHeader.addView(histTitle);
        TextView clearBtn = new TextView(this);
        clearBtn.setText("Limpar");
        clearBtn.setTextColor(RED);
        clearBtn.setPadding(dp(16), dp(4), 0, dp(4));
        clearBtn.setOnClickListener(v -> {
            if (core != null) core.clearCallLogs();
            refreshHistory();
        });
        histHeader.addView(clearBtn);
        hist.addView(histHeader);
        historyBox = new LinearLayout(this);
        historyBox.setOrientation(LinearLayout.VERTICAL);
        hist.addView(historyBox);
        root.addView(hist);

        // Lista de contatos do aparelho removida a pedido (fica so o
        // historico Recentes acima); contactsBox segue null e
        // refreshContacts() vira no-op.

        setContentView(scroll);
        refreshHistory();
        if (migratedFromEmbedded) {
            final int[] tries = {0};
            final Runnable[] self = new Runnable[1];
            self[0] = () -> {
                if (tries[0]++ < 6) {
                    registerAccount();
                    if (!regOk) {
                        serverInput.postDelayed(self[0], 3000);
                    }
                }
            };
            serverInput.postDelayed(self[0], 2500);
        }
    }

    private View dialKey(String digit, String letters, int row, int col) {
        Button b = new Button(this);
        String label = digit.equals("back") ? "⌫" : digit;
        if (!letters.isEmpty()) {
            SpannableString s = new SpannableString(label + "\n" + letters);
            s.setSpan(new RelativeSizeSpan(1.5f), 0, label.length(), Spanned.SPAN_EXCLUSIVE_EXCLUSIVE);
            s.setSpan(new RelativeSizeSpan(0.55f), label.length() + 1, s.length(), Spanned.SPAN_EXCLUSIVE_EXCLUSIVE);
            b.setText(s);
        } else {
            b.setText(label);
            b.setTextSize(24);
        }
        if (digit.equals("back")) b.setTextSize(20);
        b.setTextColor(TXT);
        b.setBackground(circleRipple(Color.parseColor("#232936")));
        GridLayout.LayoutParams lp = new GridLayout.LayoutParams(
                GridLayout.spec(row), GridLayout.spec(col));
        lp.width = dp(76);
        lp.height = dp(76);
        lp.setMargins(dp(10), dp(6), dp(10), dp(6));
        lp.setGravity(Gravity.CENTER);
        b.setLayoutParams(lp);
        if (digit.equals("1")) {
            b.setOnLongClickListener(v -> {
                destInput.setText("*500");
                startCall();
                return true;
            });
        }
        if (digit.equals("back")) {
            b.setOnClickListener(v -> {
                String cur = destInput.getText().toString();
                if (!cur.isEmpty()) destInput.setText(cur.substring(0, cur.length() - 1));
            });
        } else {
            b.setOnClickListener(v -> destInput.append(digit));
            if (digit.equals("0")) {
                b.setOnLongClickListener(v -> { destInput.append("+"); return true; });
            }
        }
        return b;
    }

    private void refreshHistory() {
        if (historyBox == null) return;
        historyBox.removeAllViews();
        int missedCount = 0;
        if (core == null) {
            addHistoryEmpty();
            return;
        }
        org.linphone.core.CallLog[] logs = core.getCallLogs();
        if (logs == null || logs.length == 0) {
            addHistoryEmpty();
            return;
        }
        SimpleDateFormat fmt = new SimpleDateFormat("dd/MM HH:mm", Locale.getDefault());
        int shown = 0;
        for (org.linphone.core.CallLog log : logs) {
            if (shown++ >= 20) break;
            String remote = log.getRemoteAddress() != null
                    ? log.getRemoteAddress().getUsername() : "?";
            boolean incoming = log.getDir() == org.linphone.core.Call.Dir.Incoming;
            boolean missed = log.getStatus() != org.linphone.core.Call.Status.Success;
            if (missed) missedCount++;
            String arrow = incoming ? "↙" : "↗";
            int arrowColor = missed ? RED : (incoming ? GREEN : Color.parseColor("#5b9bd5"));
            String when = fmt.format(new Date(log.getStartDate() * 1000L));
            int dur = log.getDuration();
            String durTxt = missed ? log.getStatus().toString()
                    : String.format(Locale.getDefault(), "%d:%02d", dur / 60, dur % 60);

            LinearLayout row = new LinearLayout(this);
            row.setOrientation(LinearLayout.HORIZONTAL);
            row.setGravity(Gravity.CENTER_VERTICAL);
            row.setPadding(0, dp(10), 0, dp(10));
            row.setBackground(rounded(Color.TRANSPARENT, 12));

            TextView arr = new TextView(this);
            arr.setText(arrow);
            arr.setTextSize(20);
            arr.setTextColor(arrowColor);
            arr.setPadding(0, 0, dp(12), 0);
            row.addView(arr);

            LinearLayout texts = new LinearLayout(this);
            texts.setOrientation(LinearLayout.VERTICAL);
            TextView num = new TextView(this);
            num.setText(remote);
            num.setTextColor(TXT);
            num.setTextSize(17);
            num.setTypeface(null, android.graphics.Typeface.BOLD);
            texts.addView(num);
            TextView sub = new TextView(this);
            sub.setText(when + " • " + durTxt);
            sub.setTextColor(MUTED);
            sub.setTextSize(13);
            texts.addView(sub);
            row.addView(texts);

            final String tapNumber = remote;
            row.setOnClickListener(v -> {
                destInput.setText(tapNumber);
                destInput.setSelection(destInput.getText().length());
            });
            row.setOnTouchListener((v, ev) -> {
                if (ev.getAction() == android.view.MotionEvent.ACTION_DOWN) {
                    v.setTag(ev.getX());
                } else if (ev.getAction() == android.view.MotionEvent.ACTION_UP) {
                    float dx = ev.getX() - (Float) v.getTag();
                    if (dx > 180) {
                        destInput.setText(tapNumber);
                        destInput.setSelection(destInput.getText().length());
                        startCall();
                        return true;
                    }
                }
                return false;
            });
            historyBox.addView(row);
        }
        updateHistTitle(missedCount);
    }

    private void updateHistTitle(int missed) {
        if (histTitleView != null) {
            histTitleView.setText(missed > 0 ? "Recentes (" + missed + " perdidas)" : "Recentes");
        }
    }

    private void addHistoryEmpty() {
        TextView empty = new TextView(this);
        empty.setText("Nenhuma chamada ainda");
        empty.setTextColor(MUTED);
        empty.setPadding(0, dp(8), 0, dp(8));
        historyBox.addView(empty);
    }

    private void requestAudioPermissions() {
        ArrayList<String> perms = new ArrayList<>();
        if (checkSelfPermission(Manifest.permission.RECORD_AUDIO) != PackageManager.PERMISSION_GRANTED) {
            perms.add(Manifest.permission.RECORD_AUDIO);
        }
        if (checkSelfPermission(Manifest.permission.READ_CONTACTS) != PackageManager.PERMISSION_GRANTED) {
            perms.add(Manifest.permission.READ_CONTACTS);
        }
        if (Build.VERSION.SDK_INT >= 33
                && checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED) {
            perms.add(Manifest.permission.POST_NOTIFICATIONS);
        }
        if (Build.VERSION.SDK_INT >= 31
                && checkSelfPermission(Manifest.permission.BLUETOOTH_CONNECT) != PackageManager.PERMISSION_GRANTED) {
            perms.add(Manifest.permission.BLUETOOTH_CONNECT);
        }
        if (!perms.isEmpty()) {
            requestPermissions(perms.toArray(new String[0]), 1);
        }
    }

    private void initLinphone() {
        listener = new CoreListener() {
        @Override public void onGlobalStateChanged(org.linphone.core.Core a0, org.linphone.core.GlobalState a1, java.lang.String a2) {  }
        @Override public void onRegistrationStateChanged(org.linphone.core.Core a0, org.linphone.core.ProxyConfig a1, org.linphone.core.RegistrationState a2, java.lang.String a3) {
            lastRegState = a2;
            regOk = (a2 == org.linphone.core.RegistrationState.Ok);
            final String msg = "Registro: " + a2 + (a3 != null ? " - " + a3 : "");
            final int dot = a2 == org.linphone.core.RegistrationState.Ok ? GREEN
                    : (a2 == org.linphone.core.RegistrationState.Progress ? AMBER : RED);
            runOnUiThread(() -> { statusView.setText(msg); dotView.setTextColor(dot); if (a2 == org.linphone.core.RegistrationState.Ok && configCard != null) configCard.setVisibility(View.GONE); if (unregBtn != null) unregBtn.setVisibility(regOk ? View.VISIBLE : View.GONE); });
            if (a2 == org.linphone.core.RegistrationState.Ok) {
                try { uploadPushToken(); } catch (Exception ignored) { }
            }
        }
        @Override public void onConferenceInfoReceived(org.linphone.core.Core a0, org.linphone.core.ConferenceInfo a1) {  }
        @Override public void onPushNotificationReceived(org.linphone.core.Core a0, java.lang.String a1) {  }
        @Override public void onPreviewDisplayErrorOccurred(org.linphone.core.Core a0, int a1) {  }
        @Override public void onCallStateChanged(org.linphone.core.Core a0, org.linphone.core.Call a1, org.linphone.core.Call.State a2, java.lang.String a3) {
            if (a2 == org.linphone.core.Call.State.IncomingReceived) {
                try {
                    if (ringtone == null) {
                        ringtone = RingtoneManager.getRingtone(MainActivity.this,
                                RingtoneManager.getDefaultUri(RingtoneManager.TYPE_RINGTONE));
                    }
                    if (ringtone != null && !ringtone.isPlaying()) ringtone.play();
                } catch (Exception ignored) { }
                try {
                    NotificationManager nm = MainActivity.this.getSystemService(NotificationManager.class);
                    if (nm != null) {
                        nm.createNotificationChannel(new NotificationChannel(
                                "matupbx_incoming", "Chamadas recebidas", NotificationManager.IMPORTANCE_HIGH));
                        Intent front = new Intent(MainActivity.this, MainActivity.class);
                        front.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_CLEAR_TOP | Intent.FLAG_ACTIVITY_SINGLE_TOP);
                        PendingIntent pi = PendingIntent.getActivity(MainActivity.this, 4212, front,
                                PendingIntent.FLAG_UPDATE_CURRENT | PendingIntent.FLAG_IMMUTABLE);
                        Notification notif = new Notification.Builder(MainActivity.this, "matupbx_incoming")
                                .setContentTitle("MSoftPhone - chamada recebida")
                                .setContentText(a1 != null ? a1.getRemoteAddressAsString() : "")
                                .setSmallIcon(android.R.drawable.stat_sys_phone_call)
                                .setCategory(Notification.CATEGORY_CALL)
                                .setVisibility(Notification.VISIBILITY_PUBLIC)
                                .setContentIntent(pi)
                                .setFullScreenIntent(pi, true)
                                .setOngoing(true)
                                .build();
                        nm.notify(4212, notif);
                    }
                } catch (Exception ignored) { }
                try {
                    Intent front = new Intent(MainActivity.this, MainActivity.class);
                    front.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_CLEAR_TOP | Intent.FLAG_ACTIVITY_SINGLE_TOP);
                    MainActivity.this.startActivity(front);
                } catch (Exception ignored) { }
            } else if (a2 == org.linphone.core.Call.State.Connected || a2 == org.linphone.core.Call.State.End
                    || a2 == org.linphone.core.Call.State.Released || a2 == org.linphone.core.Call.State.Error) {
                try { if (ringtone != null && ringtone.isPlaying()) ringtone.stop(); } catch (Exception ignored) { }
                try {
                    NotificationManager nm = MainActivity.this.getSystemService(NotificationManager.class);
                    if (nm != null) nm.cancel(4212);
                } catch (Exception ignored) { }
            }
            if (a2 == org.linphone.core.Call.State.Connected || a2 == org.linphone.core.Call.State.StreamsRunning) {
                if (heldCall != null && a1 != heldCall) attendedCall = a1;
                applyAudioRoute(a1);
                final org.linphone.core.Call ca = a1;
                new android.os.Handler(android.os.Looper.getMainLooper())
                        .postDelayed(() -> applyAudioRoute(ca), 700);
            }
            if (a2 == org.linphone.core.Call.State.End || a2 == org.linphone.core.Call.State.Released
                    || a2 == org.linphone.core.Call.State.Error) {
                boolean wasAttended = (a1 == attendedCall);
                if (a1 == heldCall) heldCall = null;
                if (a1 == attendedCall) attendedCall = null;
                if (wasAttended && heldCall != null && !isTerminal(heldCall.getState())) {
                    try { heldCall.resume(); } catch (Exception ignored) { }
                    heldCall = null;
                }
            }
            final String remote = a1 != null ? a1.getRemoteAddressAsString() : "";
            updateCallUi(a2, remote);
        }
        @Override public void onNotifyPresenceReceived(org.linphone.core.Core a0, org.linphone.core.Friend a1) {  }
        @Override public void onNotifyPresenceReceivedForUriOrTel(org.linphone.core.Core a0, org.linphone.core.Friend a1, java.lang.String a2, org.linphone.core.PresenceModel a3) {  }
        @Override public void onNewSubscriptionRequested(org.linphone.core.Core a0, org.linphone.core.Friend a1, java.lang.String a2) {  }
        @Override public void onAuthenticationRequested(org.linphone.core.Core a0, org.linphone.core.AuthInfo a1, org.linphone.core.AuthMethod a2) {  }
        @Override public void onCallLogUpdated(org.linphone.core.Core a0, org.linphone.core.CallLog a1) {
            runOnUiThread(() -> refreshHistory());
        }
        @Override public void onCallIdUpdated(org.linphone.core.Core a0, java.lang.String a1, java.lang.String a2) {  }
        @Override public void onRemainingNumberOfFileTransferChanged(org.linphone.core.Core a0, int a1, int a2) {  }
        @Override public void onMessageReceived(org.linphone.core.Core a0, org.linphone.core.ChatRoom a1, org.linphone.core.ChatMessage a2) {  }
        @Override public void onNewMessageReaction(org.linphone.core.Core a0, org.linphone.core.ChatRoom a1, org.linphone.core.ChatMessage a2, org.linphone.core.ChatMessageReaction a3) {  }
        @Override public void onReactionRemoved(org.linphone.core.Core a0, org.linphone.core.ChatRoom a1, org.linphone.core.ChatMessage a2, org.linphone.core.Address a3) {  }
        @Override public void onMessagesReceived(org.linphone.core.Core a0, org.linphone.core.ChatRoom a1, org.linphone.core.ChatMessage[] a2) {  }
        @Override public void onMessageSent(org.linphone.core.Core a0, org.linphone.core.ChatRoom a1, org.linphone.core.ChatMessage a2) {  }
        @Override public void onChatRoomSessionStateChanged(org.linphone.core.Core a0, org.linphone.core.ChatRoom a1, org.linphone.core.Call.State a2, java.lang.String a3) {  }
        @Override public void onChatRoomRead(org.linphone.core.Core a0, org.linphone.core.ChatRoom a1) {  }
        @Override public void onMessageReceivedUnableDecrypt(org.linphone.core.Core a0, org.linphone.core.ChatRoom a1, org.linphone.core.ChatMessage a2) {  }
        @Override public void onIsComposingReceived(org.linphone.core.Core a0, org.linphone.core.ChatRoom a1) {  }
        @Override public void onDtmfReceived(org.linphone.core.Core a0, org.linphone.core.Call a1, int a2) {  }
        @Override public void onReferReceived(org.linphone.core.Core a0, org.linphone.core.Address a1, org.linphone.core.Headers a2, org.linphone.core.Content a3) {  }
        @Override public void onCallGoclearAckSent(org.linphone.core.Core a0, org.linphone.core.Call a1) {  }
        @Override public void onCallEncryptionChanged(org.linphone.core.Core a0, org.linphone.core.Call a1, boolean a2, java.lang.String a3) {  }
        @Override public void onCallSendMasterKeyChanged(org.linphone.core.Core a0, org.linphone.core.Call a1, java.lang.String a2) {  }
        @Override public void onCallReceiveMasterKeyChanged(org.linphone.core.Core a0, org.linphone.core.Call a1, java.lang.String a2) {  }
        @Override public void onTransferStateChanged(org.linphone.core.Core a0, org.linphone.core.Call a1, org.linphone.core.Call.State a2) {  }
        @Override public void onBuddyInfoUpdated(org.linphone.core.Core a0, org.linphone.core.Friend a1) {  }
        @Override public void onCallStatsUpdated(org.linphone.core.Core a0, org.linphone.core.Call a1, org.linphone.core.CallStats a2) {  }
        @Override public void onInfoReceived(org.linphone.core.Core a0, org.linphone.core.Call a1, org.linphone.core.InfoMessage a2) {  }
        @Override public void onSubscriptionStateChanged(org.linphone.core.Core a0, org.linphone.core.Event a1, org.linphone.core.SubscriptionState a2) {  }
        @Override public void onNotifySent(org.linphone.core.Core a0, org.linphone.core.Event a1, org.linphone.core.Content a2) {  }
        @Override public void onNotifyReceived(org.linphone.core.Core a0, org.linphone.core.Event a1, java.lang.String a2, org.linphone.core.Content a3) {  }
        @Override public void onSubscribeReceived(org.linphone.core.Core a0, org.linphone.core.Event a1, java.lang.String a2, org.linphone.core.Content a3) {  }
        @Override public void onPublishStateChanged(org.linphone.core.Core a0, org.linphone.core.Event a1, org.linphone.core.PublishState a2) {  }
        @Override public void onPublishReceived(org.linphone.core.Core a0, org.linphone.core.Event a1, java.lang.String a2, org.linphone.core.Content a3) {  }
        @Override public void onConfiguringStatus(org.linphone.core.Core a0, org.linphone.core.ConfiguringState a1, java.lang.String a2) {  }
        @Override public void onNetworkReachable(org.linphone.core.Core a0, boolean a1) {  }
        @Override public void onLogCollectionUploadStateChanged(org.linphone.core.Core a0, org.linphone.core.Core.LogCollectionUploadState a1, java.lang.String a2) {  }
        @Override public void onLogCollectionUploadProgressIndication(org.linphone.core.Core a0, int a1, int a2) {  }
        @Override public void onFriendListCreated(org.linphone.core.Core a0, org.linphone.core.FriendList a1) {  }
        @Override public void onFriendListRemoved(org.linphone.core.Core a0, org.linphone.core.FriendList a1) {  }
        @Override public void onCallCreated(org.linphone.core.Core a0, org.linphone.core.Call a1) {  }
        @Override public void onVersionUpdateCheckResultReceived(org.linphone.core.Core a0, org.linphone.core.VersionUpdateCheckResult a1, java.lang.String a2, java.lang.String a3) {  }
        @Override public void onConferenceStateChanged(org.linphone.core.Core a0, org.linphone.core.Conference a1, org.linphone.core.Conference.State a2) {  }
        @Override public void onChatRoomStateChanged(org.linphone.core.Core a0, org.linphone.core.ChatRoom a1, org.linphone.core.ChatRoom.State a2) {  }
        @Override public void onChatRoomSubjectChanged(org.linphone.core.Core a0, org.linphone.core.ChatRoom a1) {  }
        @Override public void onChatRoomEphemeralMessageDeleted(org.linphone.core.Core a0, org.linphone.core.ChatRoom a1) {  }
        @Override public void onImeeUserRegistration(org.linphone.core.Core a0, boolean a1, java.lang.String a2, java.lang.String a3) {  }
        @Override public void onQrcodeFound(org.linphone.core.Core a0, java.lang.String a1) {  }
        @Override public void onFirstCallStarted(org.linphone.core.Core a0) {  }
        @Override public void onLastCallEnded(org.linphone.core.Core a0) {  }
        @Override public void onAudioDeviceChanged(org.linphone.core.Core a0, org.linphone.core.AudioDevice a1) {  }
        @Override public void onAudioDevicesListUpdated(org.linphone.core.Core a0) {  }
        @Override public void onEcCalibrationResult(org.linphone.core.Core a0, org.linphone.core.EcCalibratorStatus a1, int a2) {  }
        @Override public void onEcCalibrationAudioInit(org.linphone.core.Core a0) {  }
        @Override public void onEcCalibrationAudioUninit(org.linphone.core.Core a0) {  }
        @Override public void onAccountRegistrationStateChanged(org.linphone.core.Core a0, org.linphone.core.Account a1, org.linphone.core.RegistrationState a2, java.lang.String a3) {  }
        @Override public void onDefaultAccountChanged(org.linphone.core.Core a0, org.linphone.core.Account a1) {  }
        @Override public void onAccountAdded(org.linphone.core.Core a0, org.linphone.core.Account a1) {  }
        @Override public void onAccountRemoved(org.linphone.core.Core a0, org.linphone.core.Account a1) {  }
        @Override public void onMessageWaitingIndicationChanged(org.linphone.core.Core a0, org.linphone.core.Event a1, org.linphone.core.MessageWaitingIndication a2) {  }
        @Override public void onSnapshotTaken(org.linphone.core.Core a0, java.lang.String a1) {  }
        @Override public void onMessageContentEdited(org.linphone.core.Core a0, org.linphone.core.ChatRoom a1, org.linphone.core.ChatMessage a2) {  }
        @Override public void onMessageRetracted(org.linphone.core.Core a0, org.linphone.core.ChatRoom a1, org.linphone.core.ChatMessage a2) {  }
        @Override public void onNewAlertTriggered(org.linphone.core.Core a0, org.linphone.core.Alert a1) {  }
        };
        try {
            if (sharedCore != null) {
                // Activity recriada (ex.: abrir pela notificacao): reutiliza o
                // mesmo core/servico e so registra o novo listener de UI.
                core = sharedCore;
                core.addListener(listener);
                return;
            }
            // Porta SIP fixa via arquivo de config (leitura no createCore):
            // contato sempre na mesma URI -> nada de contatos orfaos por reabertura.
            org.linphone.core.Config cfg;
            java.io.File cfgFile = new java.io.File(getFilesDir(), "linphonerc");
            cfg = Factory.instance().createConfig(cfgFile.getAbsolutePath());
            cfg.setInt("net", "sip_port", 5062);
            cfg.setInt("sip", "sip_port", 5062);
            cfg.setBool("net", "tls_certificate_verification_enabled", false);
            core = Factory.instance().createCoreWithConfig(cfg, this);
            try {
                core.getConfig().setInt("net", "sip_port", 5062);
                core.getConfig().setInt("sip", "sip_port", 5062);
            } catch (Exception ignored) { }
            core.setUserAgent("MatuPBX-Android", "1.0");
            core.addListener(listener);
            core.start();
            iterateRunnable = () -> {
                if (core != null) core.iterate();
                handler.postDelayed(iterateRunnable, 20);
            };
            sharedCore = core;
            sharedHandler = handler;
            iterateRunning = true;
            handler.post(iterateRunnable);
            try {
                startForegroundService(new Intent(this, CallKeepAliveService.class));
                keepAliveStarted = true;
            } catch (Exception ignored) { }
            // O FGS sobe no onPause (ver abaixo): em primeiro plano o proprio
            // Activity itera o core e nao precisa de notificacao permanente.
            statusView.setText("Pronto — configure e registre");
        } catch (Exception e) {
            statusView.setText("Erro ao iniciar: " + e.getMessage());
        }
    }

    /**
     * Envia o token FCM ao MatuPBX (POST push/register com as credenciais
     * do ramal) p/ o watcher disparar push quando houver chamada.
     * Silencioso se o Firebase nao estiver configurado (sem google-services.json).
     */
    private void uploadPushToken() {
        final String server = serverInput.getText().toString().trim();
        final String user = extInput.getText().toString().trim();
        final String pass = passInput.getText().toString();
        if (server.isEmpty() || user.isEmpty() || pass.isEmpty()) return;
        new Thread(() -> {
            try {
                String token = com.google.firebase.messaging.FirebaseMessaging.getInstance()
                        .getToken().getResult();
                if (token == null || token.isEmpty()) return;
                String host = panelHost();
                javax.net.ssl.HttpsURLConnection conn = (javax.net.ssl.HttpsURLConnection)
                        new java.net.URL("https://" + host + ":8443/snep/index.php/default/push/register").openConnection();
                javax.net.ssl.SSLContext sc = javax.net.ssl.SSLContext.getInstance("TLS");
                sc.init(null, new javax.net.ssl.TrustManager[]{
                        new javax.net.ssl.X509TrustManager() {
                            public void checkClientTrusted(java.security.cert.X509Certificate[] c, String a) { }
                            public void checkServerTrusted(java.security.cert.X509Certificate[] c, String a) { }
                            public java.security.cert.X509Certificate[] getAcceptedIssuers() { return new java.security.cert.X509Certificate[0]; }
                        }}, new java.security.SecureRandom());
                conn.setSSLSocketFactory(sc.getSocketFactory());
                conn.setHostnameVerifier((h, s) -> true);
                conn.setRequestMethod("POST");
                conn.setDoOutput(true);
                conn.setConnectTimeout(10000);
                conn.setReadTimeout(10000);
                String body = "ext=" + java.net.URLEncoder.encode(user, "UTF-8")
                        + "&pass=" + java.net.URLEncoder.encode(pass, "UTF-8")
                        + "&token=" + java.net.URLEncoder.encode(token, "UTF-8");
                conn.getOutputStream().write(body.getBytes("UTF-8"));
                conn.getResponseCode();
                conn.disconnect();
            } catch (Throwable ignored) { }
        }).start();
    }

    // Modo Tailscale: trava o servidor no nome MagicDNS da tailnet;
    // ao desmarcar, restaura o servidor manual (IP LAN) memorizado.
    private void applyTailscaleMode(boolean viaTs) {
        if (serverInput == null) return;
        SharedPreferences prefs = getSharedPreferences("matupbx", MODE_PRIVATE);
        if (viaTs) {
            String cur = serverInput.getText().toString().trim();
            if (!cur.isEmpty() && !TAILSCALE_HOST.equals(cur)) {
                prefs.edit().putString("serverManual", cur).apply();
            }
            serverInput.setText(TAILSCALE_HOST);
            serverInput.setEnabled(false);
        } else {
            String manual = prefs.getString("serverManual", "");
            if (manual.isEmpty() || TAILSCALE_HOST.equals(manual)) {
                manual = "192.168.0.10";
            }
            serverInput.setText(manual);
            serverInput.setEnabled(true);
        }
        prefs.edit().putBoolean("viaTailscale", viaTs).apply();
    }

    private static String stripPort(String addr) {
        if (addr == null) {
            return "";
        }
        int at = addr.indexOf('@');
        if (at < 0) {
            return addr;
        }
        String rest = addr.substring(at + 1);
        int end = rest.length();
        for (char c : new char[]{':', ';', '>', ' '}) {
            int i = rest.indexOf(c);
            if (i >= 0 && i < end) {
                end = i;
            }
        }
        return addr.substring(0, at + 1) + rest.substring(0, end);
    }

    private void nudgeRegister() {
        try {
            if (account != null) {
                account.refreshRegister();
            } else {
                registerAccount();
            }
        } catch (Exception ignored) { }
    }

    private String panelHost() {
        String s = serverInput.getText().toString().trim();
        return s.replaceFirst("^https?://", "").split("[/:]")[0];
    }

    private void unregisterAccount() {
        try {
            if (account != null) {
                AccountParams p = account.getParams();
                if (p != null) {
                    p.setRegisterEnabled(false);
                    account.setParams(p);
                }
                account.refreshRegister();
            }
            regOk = false;
            statusView.setText("Desregistrado");
        } catch (Exception e) {
            statusView.setText("Erro ao desregistrar: " + e.getMessage());
        }
    }

    private void registerAccount() {
        if (core == null) {
            statusView.setText("Linphone nao iniciado");
            return;
        }
        String server = serverInput.getText().toString().trim();
        String user = extInput.getText().toString().trim();
        String pass = passInput.getText().toString();
        if (server.isEmpty() || user.isEmpty() || pass.isEmpty()) {
            statusView.setText("Preencha servidor, ramal e senha");
            return;
        }
        String transport = transportSpinner.getSelectedItem().toString();
        android.content.SharedPreferences.Editor edp = getSharedPreferences("matupbx", MODE_PRIVATE).edit()
                .putString("server", server).putString("ext", user)
                .putString("pass", pass)
                .putString("transport", transport);
        if (tsCheck == null || !tsCheck.isChecked()) {
            edp.putString("serverManual", server);
        }
        edp.apply();
        try {
            // realm explicito "asterisk": e o realm do 401 do Asterisk.
            // Com realm/dominio diferentes (IP ou null) o Linphone nao casa a
            // credencial com o challenge e repete REGISTER sem Authorization.
            // passwd e o 3o parametro (username, userid, passwd, ha1, realm, domain).
            // Separa host:porta (ex.: 127.0.0.1:5063 da ponte): identidade e
            // AuthInfo usam so o host (forma que autentica na LAN); a porta
            // vai no Address do servidor via setServerAddress.
            String srvHost = server;
            int srvPort = -1;
            int colon = server.lastIndexOf(':');
            if (colon > 0 && !server.startsWith("[")
                    && server.substring(colon + 1).matches("\\d+")) {
                srvHost = server.substring(0, colon);
                srvPort = Integer.parseInt(server.substring(colon + 1));
            }
            try { core.clearAllAuthInfo(); } catch (Exception ignored) { }
            AuthInfo auth = Factory.instance().createAuthInfo(user, null, pass, null, "asterisk", srvHost);
            core.addAuthInfo(auth);
            Address identity = Factory.instance().createAddress("sip:" + user + "@" + srvHost);
            if (account != null && account.getParams() != null
                    && account.getParams().getIdentityAddress() != null
                    && stripPort(identity.toString())
                            .equalsIgnoreCase(stripPort(account.getParams().getIdentityAddress().toString()))
                    && core.getAccountList().length == 1
                    && lastRegState != org.linphone.core.RegistrationState.Failed) {
                try {
                    AccountParams cp = account.getParams();
                    if (cp != null && !cp.isRegisterEnabled()) {
                        cp.setRegisterEnabled(true);
                        account.setParams(cp);
                    }
                } catch (Exception ignored) { }
                account.refreshRegister();
                statusView.setText("Atualizando registro " + user + "@" + server + "…");
                return;
            }
            // Recria a conta do zero (com a credencial limpa acima): o
            // refresh mantinha AuthInfo persistido com dominio errado
            // (ex.: com porta, via ponte) e o registro nunca autenticava.
            // Remove TODAS as contas (zumbis de builds anteriores podem
            // coexistir e registrar em paralelo, cruzando transacoes).
            try {
                for (org.linphone.core.Account a : core.getAccountList()) {
                    try { core.removeAccount(a); } catch (Exception ignored) { }
                }
            } catch (Exception ignored) { }
            account = null;
            AccountParams params = core.createAccountParams();
            params.setIdentityAddress(identity);
            if (srvPort > 0) {
                params.setServerAddress(Factory.instance().createAddress("sip:" + srvHost + ":" + srvPort));
            } else {
                params.setServerAddr(srvHost);
            }
            params.setTransport(TransportType.valueOf(transport));
            params.setRegisterEnabled(true);
            try { params.setMwiServerAddress(identity); } catch (Exception ignored) { }
            account = core.createAccount(params);
            core.addAccount(account);
            core.setDefaultAccount(account);
            statusView.setText("Registrando " + user + "@" + server + " (" + transport + ")…");
        } catch (Exception e) {
            statusView.setText("Erro no registro: " + e.getMessage());
        }
    }

    private void startCall() {
        if (core == null) {
            statusView.setText("Linphone nao iniciado");
            return;
        }
        String dest = destInput.getText().toString().trim();
        String server = serverInput.getText().toString().trim();
        if (dest.isEmpty()) {
            statusView.setText("Informe o destino");
            return;
        }
        if (!dest.contains("@")) {
            dest = "sip:" + dest + "@" + server;
        }
        try {
            core.invite(dest);
            statusView.setText("Ligando para " + dest + "…");
            callControls.setVisibility(View.VISIBLE);
        } catch (Exception e) {
            statusView.setText("Erro ao ligar: " + e.getMessage());
        }
    }

    @Override
    protected void onResume() {
        super.onResume();
        refreshFsiButton();
        refreshContacts("");
        syncCurrentCall();
    }


    private void refreshFsiButton() {
        if (batteryBtn != null) {
            try {
                android.os.PowerManager pm = getSystemService(android.os.PowerManager.class);
                boolean ignoring = pm != null && pm.isIgnoringBatteryOptimizations(getPackageName());
                batteryBtn.setVisibility(ignoring ? View.GONE : View.VISIBLE);
            } catch (Exception ignored) { }
        }
        if (fsiBtn == null) return;
        boolean show = false;
        if (Build.VERSION.SDK_INT >= 34) {
            try {
                android.app.NotificationManager nm = getSystemService(android.app.NotificationManager.class);
                show = nm != null && !nm.canUseFullScreenIntent();
            } catch (Exception ignored) { }
        }
        fsiBtn.setVisibility(show ? View.VISIBLE : View.GONE);
    }

    private void startTimer() {
        stopTimer();
        timerRunnable = () -> {
            if (timerView != null && callStartMs > 0) {
                long sec = (System.currentTimeMillis() - callStartMs) / 1000;
                long h = sec / 3600, m = (sec % 3600) / 60, s = sec % 60;
                timerView.setText(h > 0
                        ? String.format(java.util.Locale.getDefault(), "%d:%02d:%02d", h, m, s)
                        : String.format(java.util.Locale.getDefault(), "%02d:%02d", m, s));
            }
            if (callStartMs > 0) handler.postDelayed(timerRunnable, 500);
        };
        handler.post(timerRunnable);
    }

    private void stopTimer() {
        if (timerRunnable != null) handler.removeCallbacks(timerRunnable);
        timerRunnable = null;
    }

    private void updateCallUi(final org.linphone.core.Call.State state, final String remote) {
        runOnUiThread(() -> {
            if (statusView == null) return;
            statusView.setText("Chamada: " + state + " " + (remote != null ? remote : ""));
            boolean endedState = state == org.linphone.core.Call.State.End
                    || state == org.linphone.core.Call.State.Released
                    || state == org.linphone.core.Call.State.Error
                    || state == org.linphone.core.Call.State.Idle;
            if (dialCard != null) dialCard.setVisibility(endedState ? View.VISIBLE : View.GONE);
            if (timerView != null) timerView.setVisibility(endedState ? View.GONE : View.VISIBLE);
            if (dtmfCard != null) dtmfCard.setVisibility(endedState ? View.GONE : View.VISIBLE);
            if (transferRow != null) transferRow.setVisibility(endedState ? View.GONE : View.VISIBLE);
            if (transferBtn != null && (state == org.linphone.core.Call.State.Connected
                    || state == org.linphone.core.Call.State.StreamsRunning
                    || state == org.linphone.core.Call.State.Paused
                    || state == org.linphone.core.Call.State.Pausing)) {
                transferBtn.setText(heldCall != null && attendedCall != null ? "Completar transf." : "Transferir");
            }
            boolean incallNow = state == org.linphone.core.Call.State.Connected
                    || state == org.linphone.core.Call.State.StreamsRunning
                    || state == org.linphone.core.Call.State.Paused
                    || state == org.linphone.core.Call.State.Pausing
                    || state == org.linphone.core.Call.State.Resuming;
            if (muteBtn != null) muteBtn.setVisibility(incallNow ? View.VISIBLE : View.GONE);
            if (holdBtn != null) {
                holdBtn.setVisibility(incallNow ? View.VISIBLE : View.GONE);
                boolean paused = state == org.linphone.core.Call.State.Paused
                        || state == org.linphone.core.Call.State.Pausing;
                holdBtn.setText(paused ? "Retomar" : "Pausa");
            }
            if (state == org.linphone.core.Call.State.Connected
                    || state == org.linphone.core.Call.State.StreamsRunning) {
                if (callStartMs == 0) {
                    callStartMs = System.currentTimeMillis();
                    startTimer();
                }
            } else if (endedState) {
                callStartMs = 0;
                stopTimer();
                if (timerView != null) timerView.setText("00:00");
            }
            boolean incoming = state == org.linphone.core.Call.State.IncomingReceived;
            if (answerBtn != null) {
                answerBtn.setEnabled(incoming);
                answerBtn.setVisibility(incoming ? View.VISIBLE : View.GONE);
            }
            if (speakerBtn != null) {
                boolean incall = state == org.linphone.core.Call.State.Connected
                        || state == org.linphone.core.Call.State.StreamsRunning;
                speakerBtn.setVisibility(incall ? View.VISIBLE : View.GONE);
                if (incall) {
                    try {
                        org.linphone.core.AudioDevice cur = core != null ? core.getOutputAudioDevice() : null;
                        boolean spk = cur != null && cur.getType() != null
                                && "speaker".equalsIgnoreCase(cur.getType().name());
                        speakerBtn.setText(spk ? "Fone" : "Viva-voz");
                    } catch (Exception ignored) { }
                }
            }
            boolean ended = state == org.linphone.core.Call.State.End
                    || state == org.linphone.core.Call.State.Released
                    || state == org.linphone.core.Call.State.Error;
            if (callControls != null) callControls.setVisibility(ended ? View.GONE : View.VISIBLE);
            refreshHistory();
        });
    }

    private void syncCurrentCall() {
        try {
            if (core != null && core.getCurrentCall() != null) {
                org.linphone.core.Call c = core.getCurrentCall();
                updateCallUi(c.getState(), c.getRemoteAddressAsString());
            }
        } catch (Exception ignored) { }
    }

    @Override
    protected void onNewIntent(android.content.Intent intent) {
        super.onNewIntent(intent);
        setIntent(intent);
        syncCurrentCall();
    }

    private void toggleMute() {
        try {
            org.linphone.core.Call c = core != null ? core.getCurrentCall() : null;
            if (c == null) return;
            boolean m = !c.getMicrophoneMuted();
            c.setMicrophoneMuted(m);
            muteBtn.setText(m ? "Desmudar" : "Mudo");
            muteBtn.setBackground(rounded(m ? RED : Color.parseColor("#39415a"), 26));
        } catch (Exception e) {
            statusView.setText("Erro mudo: " + e.getMessage());
        }
    }

    private boolean speakerOn = false;

    private boolean isTerminal(org.linphone.core.Call.State st) {
        return st == org.linphone.core.Call.State.Released
                || st == org.linphone.core.Call.State.Error
                || st == org.linphone.core.Call.State.End;
    }

    // Chamada pausada "de verdade": getCurrentCall pode apontar para a 2a
    // chamada (ja encerrada) da transferencia assistida; nesse caso o
    // Retomar precisa mirar a pausada (heldCall / qualquer Paused).
    private org.linphone.core.Call pausedCall() {
        try {
            org.linphone.core.Call c = core != null ? core.getCurrentCall() : null;
            if (c != null && !isTerminal(c.getState())
                    && (c.getState() == org.linphone.core.Call.State.Paused
                        || c.getState() == org.linphone.core.Call.State.Pausing)) {
                return c;
            }
        } catch (Exception ignored) { }
        if (heldCall != null && !isTerminal(heldCall.getState())) return heldCall;
        try {
            if (core != null) {
                for (org.linphone.core.Call k : core.getCalls()) {
                    if (k.getState() == org.linphone.core.Call.State.Paused
                            || k.getState() == org.linphone.core.Call.State.Pausing) {
                        return k;
                    }
                }
            }
        } catch (Exception ignored) { }
        return null;
    }

    // Rota de audio: MODE_IN_COMMUNICATION + dispositivo por tipo
    // (speaker / headset bluetooth|fio / earpiece). Retorna o nome aplicado.
    private boolean[] presentOutputs(android.media.AudioManager am) {
        boolean[] r = new boolean[]{false, false}; // [wired, bluetooth]
        try {
            if (am == null) return r;
            for (android.media.AudioDeviceInfo di
                    : am.getDevices(android.media.AudioManager.GET_DEVICES_OUTPUTS)) {
                int tp = di.getType();
                if (tp == android.media.AudioDeviceInfo.TYPE_WIRED_HEADSET
                        || tp == android.media.AudioDeviceInfo.TYPE_WIRED_HEADPHONES) {
                    r[0] = true;
                }
                if (tp == android.media.AudioDeviceInfo.TYPE_BLUETOOTH_SCO
                        || tp == android.media.AudioDeviceInfo.TYPE_BLE_HEADSET
                        || tp == android.media.AudioDeviceInfo.TYPE_BLUETOOTH_A2DP) {
                    r[1] = true;
                }
            }
        } catch (Exception ignored) { }
        return r;
    }

    private String applyAudioRoute(org.linphone.core.Call c) {
        // Automatico:speakerOn= > viva-voz; fone/BT so se o Android ve
        // a saida presente; senao ouvinte interno (nunca Bluetooth fantasma).
        android.media.AudioManager am = (android.media.AudioManager)
                getSystemService(AUDIO_SERVICE);
        boolean[] pres = presentOutputs(am);
        String kind = speakerOn ? "speaker"
                : (pres[0] || pres[1] ? "headset" : "earpiece");
        return applyAudioRoute(c, kind);
    }

    private String applyAudioRoute(org.linphone.core.Call c, String kind) {
        try {
            android.media.AudioManager am = (android.media.AudioManager)
                    getSystemService(AUDIO_SERVICE);
            boolean wantSpeaker = "speaker".equals(kind);
            boolean[] pres = presentOutputs(am);
            if (am != null) {
                am.setMode(android.media.AudioManager.MODE_IN_COMMUNICATION);
                am.setSpeakerphoneOn(wantSpeaker);
                try {
                    if (am.getStreamVolume(android.media.AudioManager.STREAM_VOICE_CALL) == 0) {
                        am.setStreamVolume(android.media.AudioManager.STREAM_VOICE_CALL, 3, 0);
                    }
                } catch (Exception ignored) { }
            }
            org.linphone.core.Call call = c != null ? c
                    : (core != null ? core.getCurrentCall() : null);
            if (call == null || core == null) return null;
            org.linphone.core.AudioDevice best = null;
            org.linphone.core.AudioDevice earpiece = null;
            for (org.linphone.core.AudioDevice d : core.getAudioDevices()) {
                String tn = d.getType() != null ? d.getType().name() : "";
                String tnl = tn.toLowerCase();
                String dn = d.getDeviceName() != null
                        ? d.getDeviceName().toLowerCase() : "";
                if ("earpiece".equals(tnl)) earpiece = d;
                if (wantSpeaker) {
                    if ("speaker".equals(tnl)) best = d;
                } else if ("headset".equals(kind)) {
                    if (pres[1] && (tnl.contains("bluetooth") || dn.contains("bluetooth"))) {
                        best = d;
                        if (am != null) {
                            try {
                                am.setBluetoothScoOn(true);
                                am.startBluetoothSco();
                            } catch (Exception ignored) { }
                        }
                    } else if (best == null && ("headset".equals(tnl)
                            || dn.contains("headset") || dn.contains("headphone")
                            || dn.contains("wired"))) {
                        best = d;
                    }
                } else if ("earpiece".equals(kind)) {
                    if ("earpiece".equals(tnl)) best = d;
                }
            }
            if (best == null && !"speaker".equals(kind)) best = earpiece;
            if (best != null) {
                call.setOutputAudioDevice(best);
                try {
                    for (org.linphone.core.AudioDevice d : core.getAudioDevices()) {
                        String dn2 = d.getDeviceName() != null
                                ? d.getDeviceName().toLowerCase() : "";
                        String bdn = best.getDeviceName() != null
                                ? best.getDeviceName().toLowerCase() : "";
                        if (!bdn.isEmpty() && bdn.equals(dn2)) {
                            call.setInputAudioDevice(d);
                            break;
                        }
                    }
                } catch (Exception ignored) { }
                if (speakerBtn != null && best.getType() != null) {
                    speakerBtn.setText("speaker".equalsIgnoreCase(best.getType().name())
                            ? "Fone" : "Viva-voz");
                }
                String nm = best.getDeviceName();
                return nm != null && !nm.isEmpty() ? nm : best.getType().name();
            }
        } catch (Exception ignored) { }
        return null;
    }

    private void toggleHold() {
        try {
            org.linphone.core.Call p = pausedCall();
            if (p != null) {
                p.resume();
                if (p == heldCall) {
                    heldCall = null;
                    attendedCall = null;
                }
                applyAudioRoute(p);
                return;
            }
            org.linphone.core.Call c = core != null ? core.getCurrentCall() : null;
            if (c == null || isTerminal(c.getState())) return;
            c.pause();
        } catch (Exception e) {
            statusView.setText("Erro pausa: " + e.getMessage());
        }
    }

    private void sendDtmf(char d) {
        try {
            org.linphone.core.Call c = core != null ? core.getCurrentCall() : null;
            if (c != null) c.sendDtmf(d);
        } catch (Exception ignored) { }
    }

    private void refreshContacts(String filter) {
        if (contactsBox == null) return;
        contactsBox.removeAllViews();
        if (checkSelfPermission(Manifest.permission.READ_CONTACTS) != PackageManager.PERMISSION_GRANTED) {
            TextView hint = new TextView(this);
            hint.setText("Toque para permitir acesso aos contatos");
            hint.setTextColor(AMBER);
            hint.setPadding(0, dp(10), 0, dp(10));
            hint.setOnClickListener(v -> requestPermissions(
                    new String[]{Manifest.permission.READ_CONTACTS}, 2));
            contactsBox.addView(hint);
            return;
        }
        String q = filter == null ? "" : filter.trim().toLowerCase(java.util.Locale.getDefault());
        int shown = 0;
        try {
            android.database.Cursor cur = getContentResolver().query(
                    android.provider.ContactsContract.CommonDataKinds.Phone.CONTENT_URI,
                    new String[]{
                            android.provider.ContactsContract.CommonDataKinds.Phone.DISPLAY_NAME,
                            android.provider.ContactsContract.CommonDataKinds.Phone.NUMBER},
                    null, null,
                    android.provider.ContactsContract.CommonDataKinds.Phone.DISPLAY_NAME + " ASC");
            if (cur != null) {
                while (cur.moveToNext() && shown < 30) {
                    String name = cur.getString(0);
                    String num = cur.getString(1);
                    if (name == null || num == null) continue;
                    String digits = num.replaceAll("[^0-9+]", "");
                    if (!q.isEmpty()
                            && !name.toLowerCase(java.util.Locale.getDefault()).contains(q)
                            && !digits.contains(q.replaceAll("[^0-9+]", ""))) {
                        continue;
                    }
                    LinearLayout row = new LinearLayout(this);
                    row.setOrientation(LinearLayout.VERTICAL);
                    row.setPadding(0, dp(8), 0, dp(8));
                    TextView nm = new TextView(this);
                    nm.setText(name);
                    nm.setTextColor(TXT);
                    nm.setTextSize(16);
                    nm.setTypeface(null, android.graphics.Typeface.BOLD);
                    row.addView(nm);
                    TextView nb = new TextView(this);
                    nb.setText(num);
                    nb.setTextColor(MUTED);
                    nb.setTextSize(13);
                    row.addView(nb);
                    final String dialNumber = digits;
                    row.setOnClickListener(v -> {
                        destInput.setText(dialNumber);
                        startCall();
                    });
                    contactsBox.addView(row);
                    shown++;
                }
                cur.close();
            }
        } catch (Exception e) {
            TextView err = new TextView(this);
            err.setText("Erro ao ler contatos: " + e.getMessage());
            err.setTextColor(MUTED);
            contactsBox.addView(err);
            return;
        }
        if (shown == 0) {
            TextView empty = new TextView(this);
            empty.setText("Nenhum contato");
            empty.setTextColor(MUTED);
            empty.setPadding(0, dp(8), 0, dp(8));
            contactsBox.addView(empty);
        }
    }

    private String resolveSipUri(String dest) {
        String server = serverInput.getText().toString().trim();
        if (dest.contains("@")) {
            return dest.startsWith("sip:") ? dest : "sip:" + dest;
        }
        return "sip:" + dest + "@" + server;
    }

    private void toggleTransfer() {
        if (core == null) return;
        try {
            // Assistida: completa a transferencia entre a chamada pausada e a nova
            if (heldCall != null && attendedCall != null) {
                heldCall.transferToAnother(attendedCall);
                statusView.setText("Transferindo (assistida)…");
                final org.linphone.core.Call hRef = heldCall;
                final org.linphone.core.Call aRef = attendedCall;
                new android.os.Handler(android.os.Looper.getMainLooper()).postDelayed(() -> {
                    try {
                        if (aRef != null && !isTerminal(aRef.getState())
                                && hRef != null && !isTerminal(hRef.getState())
                                && hRef.getState() == org.linphone.core.Call.State.Paused) {
                            statusView.setText("Assistida nao completou: desligue a 2a chamada e volte com Transferir");
                        }
                    } catch (Exception ignored) { }
                }, 4000);
                return;
            }
            org.linphone.core.Call c = core.getCurrentCall();
            org.linphone.core.Call p = pausedCall();
            if ((c == null || isTerminal(c.getState())) && p != null) c = p;
            if (c == null || isTerminal(c.getState())) {
                statusView.setText("Ligação encerrada — faça uma nova chamada");
                return;
            }
            String dest = transferInput.getText().toString().trim();
            if (dest.isEmpty()) dest = destInput.getText().toString().trim();
            String digits = dest.replaceAll("[^0-9*#]", "");
            if (digits.isEmpty()) {
                statusView.setText("Informe o destino da transferencia");
                return;
            }
            long delay = 0;
            if (p != null && p == c) {
                c.resume();
                delay = 900;
            }
            statusView.setText("Transferindo para " + dest + "…");
            // Cega por DTMF (*1) do Asterisk; redirect AMI so como reserva.
            blindTransferDtmf(c, digits, delay);
        } catch (Exception e) {
            statusView.setText("Erro ao transferir: " + e.getMessage());
        }
    }

    private void startAttendedCall() {
        if (core == null) return;
        try {
            org.linphone.core.Call cur = core.getCurrentCall();
            if (cur == null) return;
            String dest = transferInput.getText().toString().trim();
            if (dest.isEmpty()) dest = destInput.getText().toString().trim();
            if (dest.isEmpty()) {
                statusView.setText("Informe o destino da nova chamada");
                return;
            }
            if (attendedCall != null) {
                statusView.setText("Ja ha uma segunda chamada em andamento");
                return;
            }
            cur.pause();
            heldCall = cur;
            attendedCall = null;
            core.invite(resolveSipUri(dest));
            statusView.setText("Nova chamada para " + dest + " (pausando a atual)…");
        } catch (Exception e) {
            statusView.setText("Erro na nova chamada: " + e.getMessage());
        }
    }

    // Transferencia cega por DTMF do Asterisk (feature *1): semantica de
    // ponte correta (quem recebeu segue com o destino mesmoapos desligar).
    // Se a perna continuar ativa apos a sequencia, cai para o redirect AMI.
    private void blindTransferDtmf(final org.linphone.core.Call c, final String dest, long initialDelay) {
        final String seq = "*1" + dest + "#";
        final android.os.Handler h = new android.os.Handler(android.os.Looper.getMainLooper());
        for (int i = 0; i < seq.length(); i++) {
            final char ch = seq.charAt(i);
            h.postDelayed(() -> {
                try { c.sendDtmf(ch); } catch (Exception ignored) { }
            }, initialDelay + 250L * i);
        }
        h.postDelayed(() -> {
            try {
                if (!isTerminal(c.getState())) {
                    serverRedirectTransfer(dest, c);
                }
            } catch (Exception ignored) { }
        }, initialDelay + 250L * seq.length() + 3000);
    }

    private void serverRedirectTransfer(final String dest, final org.linphone.core.Call call) {
        final String server = panelHost();
        final String user = extInput.getText().toString().trim();
        final String pass = passInput.getText().toString();
        if (pass.isEmpty()) {
            configCard.setVisibility(View.VISIBLE);
            statusView.setText("Falta a senha do ramal: digite nas configurações (⚙) e toque Registrar");
            return;
        }
        new Thread(() -> {
            String result = "Falha na transferencia (servidor)";
            try {
                String host = server.replaceFirst("^https?://", "").split("[/:]")[0];
                javax.net.ssl.HttpsURLConnection conn = (javax.net.ssl.HttpsURLConnection)
                        new java.net.URL("https://" + host + ":8443/snep/index.php/default/push/transfer").openConnection();
                javax.net.ssl.SSLContext sc = javax.net.ssl.SSLContext.getInstance("TLS");
                sc.init(null, new javax.net.ssl.TrustManager[]{
                        new javax.net.ssl.X509TrustManager() {
                            public void checkClientTrusted(java.security.cert.X509Certificate[] c2, String a) { }
                            public void checkServerTrusted(java.security.cert.X509Certificate[] c2, String a) { }
                            public java.security.cert.X509Certificate[] getAcceptedIssuers() { return new java.security.cert.X509Certificate[0]; }
                        }}, new java.security.SecureRandom());
                conn.setSSLSocketFactory(sc.getSocketFactory());
                conn.setHostnameVerifier((h, s) -> true);
                conn.setRequestMethod("POST");
                conn.setDoOutput(true);
                conn.setConnectTimeout(10000);
                conn.setReadTimeout(10000);
                String body = "ext=" + java.net.URLEncoder.encode(user, "UTF-8")
                        + "&pass=" + java.net.URLEncoder.encode(pass, "UTF-8")
                        + "&target=" + java.net.URLEncoder.encode(dest, "UTF-8");
                conn.getOutputStream().write(body.getBytes("UTF-8"));
                int code = conn.getResponseCode();
                java.io.InputStream is = code >= 400 ? conn.getErrorStream() : conn.getInputStream();
                String resp = "";
                if (is != null) {
                    byte[] buf = new byte[512];
                    int n = is.read(buf);
                    if (n > 0) resp = new String(buf, 0, n, "UTF-8");
                }
                conn.disconnect();
                if (resp.contains("\"ok\":true")) {
                    result = "Transferindo para " + dest + "…";
                } else if (code == 401) {
                    result = "Senha do ramal incorreta: confira nas configurações (⚙ → Registrar)";
                }
            } catch (Throwable ignored) { }
            final String r2 = result;
            runOnUiThread(() -> statusView.setText(r2));
        }).start();
    }

    private void toggleSpeaker() {
        if (core == null) return;
        try {
            org.linphone.core.Call c = core.getCurrentCall();
            org.linphone.core.AudioDevice cur = c != null
                    ? c.getOutputAudioDevice() : core.getOutputAudioDevice();
            String ct = cur != null && cur.getType() != null
                    ? cur.getType().name().toLowerCase() : "";
            String next;
            if (ct.contains("speaker")) {
                next = "headset";
            } else if (ct.contains("bluetooth") || ct.contains("headset")) {
                next = "earpiece";
            } else {
                next = "speaker";
            }
            speakerOn = "speaker".equals(next);
            String applied = applyAudioRoute(c, next);
            if (applied == null && !"earpiece".equals(next)) {
                applied = applyAudioRoute(c, "earpiece");
            }
            statusView.setText("Áudio: " + (applied != null ? applied : next));
        } catch (Exception e) {
            statusView.setText("Erro de audio: " + e.getMessage());
        }
    }

    @Override
    protected void onDestroy() {
        // NAO remover o listener com o keep-alive ativo: ele e quem toca e
        // posta a notificacao de chamada recebida se a tela for destruida
        // (voltar/fechar). A nova instancia registra outro listener e o
        // onResume sincroniza a UI com a chamada em andamento.
        if (!keepAliveStarted) {
            try { if (core != null && listener != null) core.removeListener(listener); } catch (Exception ignored) { }
        }
        // Com o servico em segundo plano ativo, o core continua iterando
        // (handler segue na main looper) p/ manter registro/chamadas.
        if (!keepAliveStarted) {
            stopTimer();
            if (iterateRunnable != null) handler.removeCallbacks(iterateRunnable);
            if (sharedHandler != null && iterateRunnable != null) sharedHandler.removeCallbacks(iterateRunnable);
            if (core != null) {
                try { core.stop(); } catch (Exception ignored) { }
                core = null;
                sharedCore = null;
                iterateRunning = false;
            }
        }
        super.onDestroy();
    }
}
