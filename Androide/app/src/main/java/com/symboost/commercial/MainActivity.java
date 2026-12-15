package com.symboost.commercial;

import android.Manifest;
import android.app.Activity;
import android.content.ActivityNotFoundException;
import android.content.Intent;
import android.content.pm.PackageManager;
import android.content.res.ColorStateList;
import android.graphics.Color;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.view.Gravity;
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
import android.widget.ProgressBar;
import android.widget.TextView;

public final class MainActivity extends Activity {
    private static final String APP_HOST = "sym-boost.com";
    private static final String APP_START_URL = "https://sym-boost.com/";
    private static final int FILE_CHOOSER_REQUEST = 7101;
    private static final int LOCATION_PERMISSION_REQUEST = 7102;

    private WebView webView;
    private ProgressBar progressBar;
    private ValueCallback<Uri[]> pendingFileCallback;
    private GeolocationPermissions.Callback pendingLocationCallback;
    private String pendingLocationOrigin;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);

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

        progressBar = new ProgressBar(this, null, android.R.attr.progressBarStyleHorizontal);
        progressBar.setMax(100);
        progressBar.setProgressTintList(ColorStateList.valueOf(Color.rgb(213, 17, 50)));
        progressBar.setProgressBackgroundTintList(ColorStateList.valueOf(Color.rgb(255, 225, 231)));
        progressBar.setIndeterminate(false);

        root.addView(webView, new FrameLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT,
                ViewGroup.LayoutParams.MATCH_PARENT
        ));
        FrameLayout.LayoutParams progressLayout = new FrameLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT,
                dp(3),
                Gravity.TOP
        );
        root.addView(progressBar, progressLayout);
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
        if (webView != null && webView.canGoBack()) {
            webView.goBack();
            return;
        }
        super.onBackPressed();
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

    private void showNetworkError() {
        if (webView == null || isFinishing()) return;
        progressBar.setVisibility(View.GONE);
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
            progressBar.setProgress(0);
            progressBar.setVisibility(View.VISIBLE);
        }

        @Override
        public void onPageFinished(WebView view, String url) {
            CookieManager.getInstance().flush();
            progressBar.setVisibility(View.GONE);
        }

        @Override
        public void onReceivedError(WebView view, WebResourceRequest request, WebResourceError error) {
            if (request.isForMainFrame()) runOnUiThread(MainActivity.this::showNetworkError);
        }
    }

    private final class CommercialWebChromeClient extends WebChromeClient {
        @Override
        public void onProgressChanged(WebView view, int newProgress) {
            progressBar.setProgress(newProgress);
            progressBar.setVisibility(newProgress >= 100 ? View.GONE : View.VISIBLE);
        }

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
