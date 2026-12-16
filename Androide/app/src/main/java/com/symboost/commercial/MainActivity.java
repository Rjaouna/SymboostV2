package com.symboost.commercial;

import android.Manifest;
import android.app.Activity;
import android.content.ActivityNotFoundException;
import android.content.Intent;
import android.content.pm.PackageManager;
import android.graphics.Color;
import android.graphics.Canvas;
import android.graphics.LinearGradient;
import android.graphics.Paint;
import android.graphics.Shader;
import android.os.SystemClock;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.view.View;
import android.view.ViewGroup;
import android.webkit.CookieManager;
import android.webkit.GeolocationPermissions;
import android.webkit.PermissionRequest;
import android.webkit.ValueCallback;
import android.webkit.WebChromeClient;
import android.webkit.WebResourceError;
import android.webkit.WebResourceRequest;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import android.widget.FrameLayout;
import java.io.BufferedReader;
import java.io.InputStreamReader;
import java.nio.charset.StandardCharsets;

public final class MainActivity extends Activity {
    private static final String APP_HOST = "sym-boost.com";
    private static final String APP_START_URL = "https://sym-boost.com/";
    private static final int FILE_CHOOSER_REQUEST = 7101;
    private static final int LOCATION_PERMISSION_REQUEST = 7102;

    private WebView webView;
    private LoadingSkeleton loadingSkeleton;
    private long navigationSequence;
    private String fullscreenScript;
    private ValueCallback<Uri[]> pendingFileCallback;
    private GeolocationPermissions.Callback pendingLocationCallback;
    private String pendingLocationOrigin;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);

        try (BufferedReader reader = new BufferedReader(new InputStreamReader(
                getAssets().open("commercial_fullscreen.js"), StandardCharsets.UTF_8))) {
            StringBuilder script = new StringBuilder();
            String line;
            while ((line = reader.readLine()) != null) script.append(line).append('\n');
            fullscreenScript = script.toString();
        } catch (java.io.IOException error) {
            android.util.Log.e("AppSymboost", "Impossible de charger le style plein écran", error);
        }

        getWindow().setStatusBarColor(Color.rgb(200, 16, 46));
        getWindow().setNavigationBarColor(Color.WHITE);
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            getWindow().getDecorView().setSystemUiVisibility(View.SYSTEM_UI_FLAG_LIGHT_NAVIGATION_BAR);
        }

        FrameLayout root = new FrameLayout(this);
        root.setBackgroundColor(Color.rgb(245, 246, 250));

        webView = new WebView(this);
        webView.setBackgroundColor(Color.rgb(245, 246, 250));
        webView.setOverScrollMode(View.OVER_SCROLL_NEVER);
        webView.setWebViewClient(new CommercialWebViewClient());
        webView.setWebChromeClient(new CommercialWebChromeClient());

        WebSettings settings = webView.getSettings();
        settings.setJavaScriptEnabled(true);
        settings.setUserAgentString(settings.getUserAgentString() + " AppSymboost/1");
        settings.setUseWideViewPort(true);
        settings.setLoadWithOverviewMode(false);
        settings.setTextZoom(100);
        settings.setDomStorageEnabled(true);
        settings.setDatabaseEnabled(true);
        settings.setGeolocationEnabled(true);
        settings.setAllowFileAccess(false);
        settings.setAllowContentAccess(true);
        settings.setMixedContentMode(WebSettings.MIXED_CONTENT_NEVER_ALLOW);
        settings.setSupportMultipleWindows(false);
        settings.setJavaScriptCanOpenWindowsAutomatically(false);
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            settings.setSafeBrowsingEnabled(true);
        }

        CookieManager cookies = CookieManager.getInstance();
        cookies.setAcceptCookie(true);
        cookies.setAcceptThirdPartyCookies(webView, false);

        loadingSkeleton = new LoadingSkeleton();

        root.addView(webView, new FrameLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT,
                ViewGroup.LayoutParams.MATCH_PARENT
        ));
        root.addView(loadingSkeleton, new FrameLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT));
        setContentView(root);

        if (savedInstanceState == null) {
            webView.loadUrl(APP_START_URL);
        } else {
            webView.restoreState(savedInstanceState);
        }
    }

    @Override
    protected void onSaveInstanceState(Bundle outState) {
        webView.saveState(outState);
        super.onSaveInstanceState(outState);
    }

    @Override
    protected void onResume() {
        super.onResume();
        CookieManager.getInstance().flush();
        if (webView != null) webView.onResume();
    }

    @Override
    protected void onPause() {
        if (webView != null) webView.onPause();
        CookieManager.getInstance().flush();
        super.onPause();
    }

    @Override
    protected void onDestroy() {
        if (webView != null) {
            webView.stopLoading();
            webView.setWebChromeClient(null);
            webView.setWebViewClient(null);
            webView.destroy();
            webView = null;
        }
        super.onDestroy();
    }

    @Override
    @SuppressWarnings("deprecation")
    public void onBackPressed() {
        if (webView == null) {
            super.onBackPressed();
            return;
        }
        webView.evaluateJavascript("(function(){"
                + "var menu=document.querySelector('.sb-commercial-dock:modal');"
                + "if(menu){var close=menu.querySelector('.sb-commercial-menu-close');if(close)close.click();else menu.close();return true;}"
                + "var dialog=document.querySelector('dialog:modal');"
                + "if(dialog){if(dialog.dispatchEvent(new Event('cancel',{cancelable:true})) && dialog.open)dialog.close();return true;}"
                + "var close=document.querySelector('.sb-commercial-navigation.is-open .sb-commercial-menu-close');"
                + "if(close){close.click();return true;}return false;})()", handled -> {
            if ("true".equals(handled) || isFinishing()) return;
            if (webView != null && webView.canGoBack()) webView.goBack();
            else MainActivity.super.onBackPressed();
        });
    }

    @Override
    protected void onActivityResult(int requestCode, int resultCode, Intent data) {
        super.onActivityResult(requestCode, resultCode, data);
        if (requestCode != FILE_CHOOSER_REQUEST || pendingFileCallback == null) return;

        Uri[] results = null;
        if (resultCode == RESULT_OK && data != null) {
            if (data.getClipData() != null) {
                int count = data.getClipData().getItemCount();
                results = new Uri[count];
                for (int index = 0; index < count; index++) {
                    results[index] = data.getClipData().getItemAt(index).getUri();
                }
            } else if (data.getData() != null) {
                results = new Uri[]{data.getData()};
            }
        }
        pendingFileCallback.onReceiveValue(results);
        pendingFileCallback = null;
    }

    @Override
    public void onRequestPermissionsResult(int requestCode, String[] permissions, int[] grantResults) {
        super.onRequestPermissionsResult(requestCode, permissions, grantResults);
        if (requestCode != LOCATION_PERMISSION_REQUEST || pendingLocationCallback == null) return;

        boolean granted = false;
        for (int index = 0; index < permissions.length; index++) {
            if ((Manifest.permission.ACCESS_FINE_LOCATION.equals(permissions[index])
                    || Manifest.permission.ACCESS_COARSE_LOCATION.equals(permissions[index]))
                    && grantResults[index] == PackageManager.PERMISSION_GRANTED) {
                granted = true;
            }
        }
        pendingLocationCallback.invoke(pendingLocationOrigin, granted, false);
        pendingLocationCallback = null;
        pendingLocationOrigin = null;
    }

    private void requestWebLocation(String origin, GeolocationPermissions.Callback callback) {
        if (!isAppOrigin(origin)) {
            callback.invoke(origin, false, false);
            return;
        }

        boolean hasLocationPermission = Build.VERSION.SDK_INT < Build.VERSION_CODES.M
                || checkSelfPermission(Manifest.permission.ACCESS_FINE_LOCATION) == PackageManager.PERMISSION_GRANTED
                || checkSelfPermission(Manifest.permission.ACCESS_COARSE_LOCATION) == PackageManager.PERMISSION_GRANTED;
        if (hasLocationPermission) {
            callback.invoke(origin, true, false);
            return;
        }

        pendingLocationCallback = callback;
        pendingLocationOrigin = origin;
        requestPermissions(new String[]{
                Manifest.permission.ACCESS_FINE_LOCATION,
                Manifest.permission.ACCESS_COARSE_LOCATION
        }, LOCATION_PERMISSION_REQUEST);
    }

    private static boolean isAppOrigin(String origin) {
        Uri uri = Uri.parse(origin);
        String host = uri.getHost();
        return "https".equalsIgnoreCase(uri.getScheme())
                && host != null
                && (APP_HOST.equalsIgnoreCase(host) || ("www." + APP_HOST).equalsIgnoreCase(host));
    }

    private static boolean isAppHost(Uri uri) {
        String host = uri.getHost();
        return host != null && (APP_HOST.equalsIgnoreCase(host) || ("www." + APP_HOST).equalsIgnoreCase(host));
    }

    private void openOutsideApp(Uri uri) {
        try {
            startActivity(new Intent(Intent.ACTION_VIEW, uri));
        } catch (ActivityNotFoundException ignored) {
            // The page stays in the app if Android has no installed handler for this link.
        }
    }

    private void applyCommercialFullscreen(WebView view, String url) {
        if (fullscreenScript != null && url != null && isAppOrigin(url)) {
            view.evaluateJavascript(fullscreenScript, null);
        }
    }

    private void showNetworkError() {
        if (webView == null || isFinishing()) return;
        loadingSkeleton.setVisibility(View.GONE);
        String page = "<!doctype html><html lang='fr'><meta name='viewport' content='width=device-width,initial-scale=1'>"
                + "<meta charset='utf-8'><body style='margin:0;background:#f5f6fa;font:16px Arial;color:#172033'>"
                + "<main style='min-height:100vh;display:grid;place-content:center;padding:24px;text-align:center'>"
                + "<div style='margin:auto auto 16px;width:54px;height:54px;display:grid;place-items:center;border-radius:17px;background:#fff0f3;color:#d51132;font-size:26px'>↻</div>"
                + "<h1 style='margin:0 0 8px;font-size:21px'>Connexion interrompue</h1>"
                + "<p style='margin:0 0 20px;line-height:1.5;color:#68758a'>Vérifiez votre connexion, puis réessayez.</p>"
                + "<button onclick=\"location.href='" + APP_START_URL + "'\" style='min-height:48px;padding:0 22px;border:0;border-radius:14px;background:#d51132;color:white;font-size:15px;font-weight:600'>Réessayer</button>"
                + "</main></body></html>";
        webView.loadDataWithBaseURL("https://" + APP_HOST, page, "text/html", "UTF-8", null);
    }

    private int dp(int value) {
        return Math.round(value * getResources().getDisplayMetrics().density);
    }

    /** Lightweight viewport placeholder used while the WebView has no rendered page. */
    private final class LoadingSkeleton extends View {
        private final Paint paint = new Paint(Paint.ANTI_ALIAS_FLAG);
        private final long started = SystemClock.uptimeMillis();

        LoadingSkeleton() {
            super(MainActivity.this);
            setClickable(true);
            setImportantForAccessibility(View.IMPORTANT_FOR_ACCESSIBILITY_YES);
            setContentDescription("Chargement de l’espace commercial");
        }

        private void block(Canvas canvas, float left, float top, float right, float bottom, int color) {
            if (right <= left) return;
            paint.setShader(null);
            paint.setColor(color);
            canvas.drawRoundRect(left, top, right, bottom, dp(14), dp(14), paint);
        }

        @Override protected void onDraw(Canvas canvas) {
            super.onDraw(canvas);
            float width = getWidth();
            float margin = dp(14);
            canvas.drawColor(Color.rgb(245, 246, 250));
            paint.setColor(Color.rgb(200, 16, 46));
            canvas.drawRect(0, 0, width, dp(58), paint);
            block(canvas, margin, dp(10), margin + dp(82), dp(48), Color.WHITE);
            paint.setColor(Color.rgb(200, 16, 46));
            paint.setTypeface(android.graphics.Typeface.DEFAULT_BOLD);
            paint.setTextSize(dp(21));
            canvas.drawText("SYM", margin + dp(12), dp(36), paint);
            paint.setColor(Color.WHITE);
            paint.setTextSize(dp(14));
            canvas.drawText("Espace commercial", margin + dp(94), dp(34), paint);
            block(canvas, width - dp(50), dp(10), width - margin, dp(48), Color.WHITE);
            paint.setColor(Color.rgb(200, 16, 46));
            for (int i = 0; i < 3; i++) canvas.drawRect(width - dp(40), dp(21 + i * 5), width - dp(24), dp(23 + i * 5), paint);
            int card = Color.rgb(234, 235, 241);
            int line = Color.rgb(213, 215, 225);
            float top = dp(78);
            for (int i = 0; i < 3; i++) {
                float height = dp(i == 0 ? 116 : 78);
                block(canvas, margin, top, width - margin, top + height, card);
                float icon = top + (height - dp(40)) / 2;
                block(canvas, margin + dp(12), icon, margin + dp(52), icon + dp(40), line);
                float left = margin + dp(66);
                block(canvas, left, icon + dp(2), left + (width - left - margin) * .63f, icon + dp(12), line);
                block(canvas, left, icon + dp(21), left + (width - left - margin) * .85f, icon + dp(29), line);
                top += height + dp(12);
            }
            float phase = (SystemClock.uptimeMillis() - started) % 1800 / 1800f;
            float x = -width + phase * width * 3;
            paint.setShader(new LinearGradient(x, 0, x + width, 0,
                    new int[]{0x00ffffff, 0x55ffffff, 0x00ffffff}, null, Shader.TileMode.CLAMP));
            canvas.drawRect(0, dp(62), width, getHeight(), paint);
            paint.setShader(null);
            if (getVisibility() == View.VISIBLE && android.animation.ValueAnimator.areAnimatorsEnabled()) postInvalidateDelayed(32);
        }
    }

    private final class CommercialWebViewClient extends WebViewClient {
        @Override
        public boolean shouldOverrideUrlLoading(WebView view, WebResourceRequest request) {
            Uri uri = request.getUrl();
            String scheme = uri.getScheme();
            if ("https".equalsIgnoreCase(scheme) && isAppHost(uri)) return false;
            if ("http".equalsIgnoreCase(scheme) && isAppHost(uri)) {
                view.loadUrl(uri.buildUpon().scheme("https").build().toString());
                return true;
            }
            if ("https".equalsIgnoreCase(scheme) || "http".equalsIgnoreCase(scheme)
                    || "tel".equalsIgnoreCase(scheme) || "mailto".equalsIgnoreCase(scheme)
                    || "geo".equalsIgnoreCase(scheme) || "waze".equalsIgnoreCase(scheme)) {
                openOutsideApp(uri);
            }
            return true;
        }

        @Override
        public void onPageStarted(WebView view, String url, android.graphics.Bitmap favicon) {
            navigationSequence++;
            loadingSkeleton.animate().cancel();
            loadingSkeleton.setAlpha(1f);
            loadingSkeleton.setVisibility(View.VISIBLE);
        }

        @Override
        public void onPageCommitVisible(WebView view, String url) {
            applyCommercialFullscreen(view, url);
        }

        @Override
        public void onPageFinished(WebView view, String url) {
            applyCommercialFullscreen(view, url);
            CookieManager.getInstance().flush();
            long sequence = navigationSequence;
            view.postVisualStateCallback(0, new WebView.VisualStateCallback() {
                @Override public void onComplete(long requestId) {
                    if (webView != view || loadingSkeleton == null || sequence != navigationSequence) return;
                    if (android.animation.ValueAnimator.areAnimatorsEnabled()) {
                        loadingSkeleton.animate().alpha(0f).setDuration(140).withEndAction(() -> {
                            if (sequence == navigationSequence) loadingSkeleton.setVisibility(View.GONE);
                        }).start();
                    } else loadingSkeleton.setVisibility(View.GONE);
                }
            });
        }

        @Override
        public void onReceivedError(WebView view, WebResourceRequest request, WebResourceError error) {
            if (request.isForMainFrame()) runOnUiThread(MainActivity.this::showNetworkError);
        }
    }

    private final class CommercialWebChromeClient extends WebChromeClient {
        @Override
        public void onGeolocationPermissionsShowPrompt(String origin, GeolocationPermissions.Callback callback) {
            requestWebLocation(origin, callback);
        }

        @Override
        public void onPermissionRequest(PermissionRequest request) {
            request.deny();
        }

        @Override
        public boolean onShowFileChooser(WebView view, ValueCallback<Uri[]> filePathCallback, FileChooserParams fileChooserParams) {
            if (pendingFileCallback != null) pendingFileCallback.onReceiveValue(null);
            pendingFileCallback = filePathCallback;

            Intent picker = new Intent(Intent.ACTION_OPEN_DOCUMENT);
            picker.addCategory(Intent.CATEGORY_OPENABLE);
            String[] acceptTypes = fileChooserParams.getAcceptTypes();
            String mimeType = acceptTypes != null && acceptTypes.length == 1 && !acceptTypes[0].isEmpty()
                    ? acceptTypes[0]
                    : "*/*";
            picker.setType(mimeType);
            if (acceptTypes != null && acceptTypes.length > 1) picker.putExtra(Intent.EXTRA_MIME_TYPES, acceptTypes);
            picker.addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION);

            try {
                startActivityForResult(Intent.createChooser(picker, "Choisir un fichier"), FILE_CHOOSER_REQUEST);
                return true;
            } catch (ActivityNotFoundException ignored) {
                pendingFileCallback = null;
                filePathCallback.onReceiveValue(null);
                return false;
            }
        }
    }
}
