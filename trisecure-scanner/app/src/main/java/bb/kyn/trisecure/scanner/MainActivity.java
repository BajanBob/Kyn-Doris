package bb.kyn.trisecure.scanner;

import android.Manifest;
import android.app.Activity;
import android.content.ActivityNotFoundException;
import android.content.Intent;
import android.content.pm.PackageManager;
import android.graphics.Insets;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.view.View;
import android.view.WindowInsets;
import android.webkit.PermissionRequest;
import android.webkit.ValueCallback;
import android.webkit.WebChromeClient;
import android.webkit.WebResourceRequest;
import android.webkit.WebResourceResponse;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import android.widget.FrameLayout;
import android.widget.Toast;
import java.io.ByteArrayInputStream;
import java.io.ByteArrayOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.util.Arrays;

/** Shows the scanner page from the app's own files. The app has no internet permission. */
public class MainActivity extends Activity {
    /** Never a real website: every request to it is answered from assets. https gives the page camera and encryption access. */
    private static final String HOST = "scanner.invalid", HOME = "https://" + HOST + "/index.html";
    private static final int ASK_CAMERA = 1, PICK_PHOTO = 2;
    private WebView web;
    private PermissionRequest waiting;
    private ValueCallback<Uri[]> picker;
    private volatile byte[] photo; // the picked photo, in memory only, until the page has read it once

    @Override protected void onCreate(Bundle saved) {
        super.onCreate(saved);
        if (Build.VERSION.SDK_INT >= 33) setRecentsScreenshotEnabled(false); // keep passport details out of the app switcher
        FrameLayout root = new FrameLayout(this);
        root.setBackgroundColor(getColor(R.color.green));
        web = new WebView(this);
        root.addView(web);
        setContentView(root);
        if (Build.VERSION.SDK_INT >= 30) root.setOnApplyWindowInsetsListener((View v, WindowInsets in) -> {
            Insets i = in.getInsets(WindowInsets.Type.systemBars() | WindowInsets.Type.displayCutout() | WindowInsets.Type.ime());
            v.setPadding(i.left, i.top, i.right, i.bottom);
            return WindowInsets.CONSUMED;
        }); else root.setFitsSystemWindows(true);

        WebSettings s = web.getSettings();
        s.setJavaScriptEnabled(true);
        s.setDomStorageEnabled(true);
        s.setMediaPlaybackRequiresUserGesture(false);
        s.setAllowFileAccess(false);
        s.setAllowContentAccess(true); // photos the member picks
        web.setWebViewClient(new Pages());
        web.setWebChromeClient(new Chrome());
        web.loadUrl(HOME);
    }

    private class Pages extends WebViewClient {
        @Override public WebResourceResponse shouldInterceptRequest(WebView v, WebResourceRequest r) {
            Uri u = r.getUrl();
            if (!"https".equals(u.getScheme())) return null; // data: and blob:
            String p = u.getPath();
            if (HOST.equals(u.getHost())) try {
                if ("/index.html".equals(p)) return new WebResourceResponse("text/html", "utf-8", getAssets().open("index.html"));
                if ("/jsQR.js".equals(p)) return new WebResourceResponse("text/javascript", "utf-8", getAssets().open("jsQR.js"));
                if ("/photo".equals(p) && photo != null) {
                    ByteArrayInputStream in = new ByteArrayInputStream(photo);
                    photo = null;
                    return new WebResourceResponse("image/*", null, in);
                }
            } catch (IOException ignored) { }
            return new WebResourceResponse("text/plain", "utf-8", 404, "Not found", null, new ByteArrayInputStream(new byte[0]));
        }

        @Override public boolean shouldOverrideUrlLoading(WebView v, WebResourceRequest r) {
            Uri u = r.getUrl();
            // Only a tap by the member, and only these kinds of address, may leave the app.
            if (r.hasGesture() && u.getScheme() != null
                    && Arrays.asList("https", "http", "tel", "sms", "mailto").contains(u.getScheme())) {
                Intent i = new Intent("tel".equals(u.getScheme()) ? Intent.ACTION_DIAL
                        : "sms".equals(u.getScheme()) || "mailto".equals(u.getScheme()) ? Intent.ACTION_SENDTO : Intent.ACTION_VIEW, u);
                try { startActivity(i); }
                catch (ActivityNotFoundException e) { Toast.makeText(MainActivity.this, "No app on this phone can open that.", Toast.LENGTH_LONG).show(); }
            }
            return true;
        }

        @Override public boolean onRenderProcessGone(WebView v, android.webkit.RenderProcessGoneDetail d) { recreate(); return true; }
    }

    private class Chrome extends WebChromeClient {
        @Override public void onPermissionRequest(PermissionRequest r) {
            if (!HOST.equals(r.getOrigin().getHost()) || !Arrays.asList(r.getResources()).contains(PermissionRequest.RESOURCE_VIDEO_CAPTURE)) { r.deny(); return; }
            if (checkSelfPermission(Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED) { allow(r); return; }
            if (waiting != null) waiting.deny();
            waiting = r;
            requestPermissions(new String[]{Manifest.permission.CAMERA}, ASK_CAMERA);
        }

        @Override public boolean onShowFileChooser(WebView v, ValueCallback<Uri[]> cb, FileChooserParams p) {
            if (picker != null) picker.onReceiveValue(null);
            picker = cb;
            try { startActivityForResult(new Intent(Intent.ACTION_GET_CONTENT).addCategory(Intent.CATEGORY_OPENABLE).setType("image/*"), PICK_PHOTO); }
            catch (ActivityNotFoundException e) { picker = null; return false; }
            return true;
        }
    }

    private static void allow(PermissionRequest r) { r.grant(new String[]{PermissionRequest.RESOURCE_VIDEO_CAPTURE}); }

    @Override public void onRequestPermissionsResult(int code, String[] names, int[] got) {
        super.onRequestPermissionsResult(code, names, got);
        if (code != ASK_CAMERA || waiting == null) return;
        if (got.length > 0 && got[0] == PackageManager.PERMISSION_GRANTED) allow(waiting); else waiting.deny();
        waiting = null;
    }

    @Override protected void onActivityResult(int code, int result, Intent data) {
        super.onActivityResult(code, result, data);
        if (code != PICK_PHOTO || picker == null) return;
        picker.onReceiveValue(null);
        picker = null;
        Uri u = result == RESULT_OK && data != null ? data.getData() : null;
        if (u == null) return;
        new Thread(() -> {
            byte[] got = null;
            try (InputStream in = getContentResolver().openInputStream(u)) {
                ByteArrayOutputStream out = new ByteArrayOutputStream();
                byte[] buf = new byte[65536];
                for (int n; in != null && (n = in.read(buf)) > 0 && out.size() < 60_000_000; ) out.write(buf, 0, n);
                got = out.toByteArray();
            } catch (IOException | SecurityException ignored) { } // the page then says it can't read the photo
            photo = got;
            runOnUiThread(() -> { if (!isDestroyed()) web.evaluateJavascript("TriScan.photo('/photo?" + System.nanoTime() + "')", null); });
        }).start();
    }

    @SuppressWarnings("deprecation")
    @Override public void onBackPressed() {
        web.evaluateJavascript("!!(window.TriScan&&TriScan.back())", v -> { if (!"true".equals(v)) finish(); });
    }

    @Override protected void onStop() { web.onPause(); super.onStop(); }
    @Override protected void onStart() { super.onStart(); web.onResume(); }
    @Override protected void onDestroy() { web.destroy(); super.onDestroy(); }
}
