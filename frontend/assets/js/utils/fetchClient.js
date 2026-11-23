import { API_CONFIG } from "../config/api.js";
import { Auth } from "./auth.js";

function resolveLoginUrl() {
  const path = window.location.pathname;
  if (path.includes("/pages/admin/") || path.includes("/pages/warga/")) {
    return "../../login.html";
  }
  return "./login.html";
}

export async function apiRequest(endpoint, options = {}) {
  const url = endpoint.startsWith("http")
    ? endpoint
    : `${API_CONFIG.BASE_URL}${endpoint}`;
  const token = Auth.getToken();

  const headers = {
    Accept: "application/json",
    ...(options.headers || {}),
  };

  if (token) {
    headers["Authorization"] = `Bearer ${token}`;
  }

  const isFormData = options.body instanceof FormData;
  if (!isFormData && options.body && typeof options.body === "object") {
    headers["Content-Type"] = "application/json";
    options.body = JSON.stringify(options.body);
  }

  let response;
  try {
    response = await fetch(url, {
      ...options,
      headers,
    });
  } catch (networkErr) {
    throw new Error(
      'Gagal terhubung ke server Backend Laravel (http://127.0.0.1:8000). Pastikan Anda sudah menjalankan "php artisan serve" di terminal.',
    );
  }

  if (response.status === 401) {
    Auth.clearSession();
    if (!window.location.pathname.endsWith("login.html")) {
      window.location.href = resolveLoginUrl();
    }
  }

  const contentType = response.headers.get("content-type") || "";
  const data = contentType.includes("application/json")
    ? await response.json()
    : await response.text();

  if (!response.ok) {
    let errorMessage =
      data?.message ||
      `Error HTTP ${response.status}: Terjadi kesalahan pada server.`;
    if (data?.errors && typeof data.errors === "object") {
      const firstKey = Object.keys(data.errors)[0];
      if (firstKey && Array.isArray(data.errors[firstKey])) {
        errorMessage = data.errors[firstKey][0];
      }
    }
    const error = new Error(errorMessage);
    error.status = response.status;
    error.payload = data;
    throw error;
  }

  return data;
}

export async function openProtectedFile(endpoint, downloadFileName = null) {
  const url = endpoint.startsWith("http")
    ? endpoint
    : `${API_CONFIG.BASE_URL}${endpoint}`;
  const token = Auth.getToken();

  const response = await fetch(url, {
    method: "GET",
    headers: {
      Authorization: `Bearer ${token}`,
    },
  });

  if (!response.ok) {
    throw new Error(
      "Gagal mengakses dokumen terproteksi. Pastikan Anda memiliki otorisasi.",
    );
  }

  const contentType = response.headers.get("content-type") || "";
  const disposition = response.headers.get("content-disposition") || "";
  const blob = await response.blob();
  const blobUrl = URL.createObjectURL(blob);

  if (contentType.includes("text/html")) {
    window.open(blobUrl, "_blank");
  } else if (downloadFileName) {
    let finalName = downloadFileName;
    const match = disposition.match(/filename[^;=\n]*=((['"]).*?\2|[^;\n]*)/);
    if (match && match[1]) {
      finalName = match[1].replace(/['"]/g, "");
    }
    const a = document.createElement("a");
    a.href = blobUrl;
    a.download = finalName;
    document.body.appendChild(a);
    a.click();
    a.remove();
  } else {
    window.open(blobUrl, "_blank");
  }

  setTimeout(() => URL.revokeObjectURL(blobUrl), 60000);
}
