import { useCallback, useEffect, useState } from 'react';
import { Image as ImageIcon, RefreshCcw, Search, Trash2, Upload } from 'lucide-react';
import { api, ApiError } from '@/shared/api/client';
import { useApp } from '@/context/AppContext';
import { useDocumentTitle } from '@/shared/hooks/useAsync';
import {
  Alert,
  Badge,
  Button,
  ConfirmDialog,
  CopyButton,
  EmptyState,
  PageLoader,
  SectionHeader,
} from '@/design-system';
import type { MediaAssetItem } from '@/types/api';

function formatBytes(bytes: number): string {
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
  return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
}

export function AdminMediaPage() {
  useDocumentTitle('Media Gallery & Asset Manager');
  const { notify } = useApp();
  const [items, setItems] = useState<MediaAssetItem[]>([]);
  const [totalBytes, setTotalBytes] = useState(0);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [search, setSearch] = useState('');
  const [label, setLabel] = useState('');
  const [uploading, setUploading] = useState(false);
  const [deleteTarget, setDeleteTarget] = useState<MediaAssetItem | null>(null);
  const [deleting, setDeleting] = useState(false);

  const loadMedia = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const res = await api.get<{ items: MediaAssetItem[]; total_size_bytes: number }>('/admin/media');
      setItems(res.items);
      setTotalBytes(res.total_size_bytes);
    } catch (err) {
      setError(err instanceof ApiError ? err.firstError() : 'Could not load media library.');
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void loadMedia();
  }, [loadMedia]);

  const handleUpload = async (file: File) => {
    setUploading(true);
    try {
      const fd = new FormData();
      fd.append('file', file);
      if (label.trim()) fd.append('label', label.trim());
      const res = await api.upload<{ message: string }>('/admin/media', fd);
      notify(res.message, 'success');
      setLabel('');
      await loadMedia();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Upload failed.', 'error');
    } finally {
      setUploading(false);
    }
  };

  const confirmDelete = async () => {
    if (!deleteTarget) return;
    setDeleting(true);
    try {
      const res = await api.delete<{ message: string }>(`/admin/media/${encodeURIComponent(deleteTarget.name)}`);
      notify(res.message, 'info');
      setDeleteTarget(null);
      await loadMedia();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not delete asset.', 'error');
    } finally {
      setDeleting(false);
    }
  };

  if (loading && items.length === 0) return <PageLoader label="Loading media gallery..." />;
  if (error) {
    return (
      <Alert tone="danger" title="Could not load media gallery">
        <p>{error}</p>
        <Button size="sm" variant="secondary" className="mt-3" onClick={() => void loadMedia()}>
          <RefreshCcw className="h-3.5 w-3.5" /> Retry
        </Button>
      </Alert>
    );
  }

  const filtered = items.filter((item) =>
    `${item.name} ${item.url} ${item.source}`.toLowerCase().includes(search.trim().toLowerCase()),
  );

  return (
    <div className="space-y-6">
      <SectionHeader
        as="h1"
        eyebrow="Studio Asset Vault"
        icon={<ImageIcon className="h-3.5 w-3.5" />}
        title="Media Gallery & Image Manager"
        description="Upload magic-byte-verified JPG, PNG, or WebP assets and copy safe URLs directly into your Hero Portrait Showcase, blog covers, or marketplace packages."
        action={
          <Badge tone="emerald">
            {items.length} assets · {formatBytes(totalBytes)}
          </Badge>
        }
      />

      {/* Upload Dropzone Card */}
      <div className="df-card space-y-4 p-5">
        <div className="grid items-end gap-3 sm:grid-cols-12">
          <div className="sm:col-span-5">
            <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">
              Optional Asset Label (used in filename)
            </label>
            <input
              type="text"
              value={label}
              onChange={(e) => setLabel(e.target.value)}
              placeholder="e.g. hero-portrait-2026"
              className="df-input"
            />
          </div>
          <div className="sm:col-span-7">
            <label className="flex min-h-10 cursor-pointer flex-wrap items-center justify-between gap-2 rounded-lg border border-dashed border-[var(--border-strong)] bg-[var(--bg-subtle)] px-4 py-2 text-xs text-[var(--text-primary)] transition-colors hover:border-[var(--accent)]">
              <span className="inline-flex items-center gap-2 font-medium">
                <Upload className="h-4 w-4 text-[var(--accent)]" />
                {uploading ? 'Verifying & uploading image...' : 'Select JPG, PNG, or WebP (max 5 MB)'}
              </span>
              <input
                type="file"
                accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp"
                disabled={uploading}
                onChange={(e) => {
                  const f = e.target.files?.[0];
                  if (f) void handleUpload(f);
                  e.target.value = '';
                }}
                className="text-xs text-[var(--text-secondary)]"
              />
            </label>
          </div>
        </div>
      </div>

      {/* Search Bar */}
      <div className="relative max-w-md">
        <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-[var(--text-muted)]" />
        <input
          type="search"
          value={search}
          onChange={(e) => setSearch(e.target.value)}
          placeholder="Filter assets by filename or source..."
          aria-label="Filter media assets"
          className="df-input pl-9"
        />
      </div>

      {/* Asset Grid */}
      {filtered.length === 0 ? (
        <EmptyState
          title="No media assets match"
          description="Upload a new image above or clear your search filter."
        />
      ) : (
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
          {filtered.map((item) => (
            <div key={item.id} className="df-card df-card-hover flex min-w-0 flex-col overflow-hidden">
              <div className="relative aspect-[16/10] w-full overflow-hidden border-b border-[var(--border-hairline)] bg-[var(--bg-subtle)]">
                <img
                  src={item.url}
                  alt={item.name}
                  loading="lazy"
                  className="h-full w-full object-contain p-2"
                />
                <Badge
                  tone={item.source === 'uploaded' ? 'emerald' : 'neutral'}
                  className="absolute top-2 right-2"
                >
                  {item.source === 'uploaded' ? 'Uploaded' : 'Built-In'}
                </Badge>
              </div>
              <div className="flex flex-1 flex-col justify-between p-4">
                <div className="min-w-0">
                  <p className="truncate font-mono text-xs font-semibold text-[var(--text-primary)]">{item.name}</p>
                  <p className="mt-1 font-mono text-[11px] text-[var(--text-muted)]">
                    {formatBytes(item.size_bytes)}
                    {item.width && item.height ? ` · ${item.width}×${item.height}` : ''}
                  </p>
                </div>
                <div className="mt-3.5 flex items-center justify-between gap-2 border-t border-[var(--border-hairline)] pt-3">
                  <CopyButton text={item.url} label="Copy URL" />
                  {item.deletable && (
                    <Button
                      type="button"
                      variant="danger"
                      size="sm"
                      aria-label={`Delete ${item.name}`}
                      onClick={() => setDeleteTarget(item)}
                    >
                      <Trash2 className="h-3.5 w-3.5" />
                    </Button>
                  )}
                </div>
              </div>
            </div>
          ))}
        </div>
      )}

      <ConfirmDialog
        open={deleteTarget !== null}
        title="Delete media asset?"
        description={deleteTarget ? `Permanently delete "${deleteTarget.name}"? Any page referencing ${deleteTarget.url} will no longer load this image.` : ''}
        confirmLabel="Delete Asset"
        loading={deleting}
        onConfirm={confirmDelete}
        onClose={() => !deleting && setDeleteTarget(null)}
      />
    </div>
  );
}
