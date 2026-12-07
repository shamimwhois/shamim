import { useEffect, useState } from 'react';
import { Image as ImageIcon, Sparkles, Wand2 } from 'lucide-react';
import { api, ApiError } from '@/shared/api/client';
import { useApp } from '@/context/AppContext';
import { Alert, Badge, Button, Modal } from '@/design-system';

interface AiCapabilities {
  enabled: boolean;
  provider?: string;
  text_ready?: boolean;
  image_ready?: boolean;
  reason?: string | null;
}

export function PostAiDrawer({
  open,
  onClose,
  title,
  body,
  onApplyDraft,
  onApplyCorrection,
  onInsertMarkdown,
}: {
  open: boolean;
  onClose: () => void;
  title: string;
  body: string;
  onApplyDraft: (draft: { title?: string; excerpt?: string; body?: string }) => void;
  onApplyCorrection: (nextBody: string) => void;
  onInsertMarkdown: (snippet: string) => void;
}) {
  const { notify } = useApp();
  const [caps, setCaps] = useState<AiCapabilities | null>(null);
  const [topic, setTopic] = useState('');
  const [tone, setTone] = useState<'technical' | 'executive' | 'tutorial'>('technical');
  const [imagePrompt, setImagePrompt] = useState('');
  const [busy, setBusy] = useState<string | null>(null);
  const [statusError, setStatusError] = useState<string | null>(null);

  useEffect(() => {
    if (!open) return;
    setStatusError(null);
    api
      .get<AiCapabilities>('/dashboard/editor/ai/capabilities')
      .then(setCaps)
      .catch(() => setCaps({ enabled: false, reason: 'AI capabilities unavailable.' }));
  }, [open]);

  const handleGenerate = async () => {
    const promptTopic = (topic || title).trim();
    if (!promptTopic) {
      setStatusError('Enter an article topic or title first.');
      return;
    }
    setBusy('generate');
    setStatusError(null);
    try {
      const res = await api.post<{ title?: string; excerpt?: string; body?: string; markdown?: string }>(
        '/dashboard/editor/ai/generate',
        { topic: promptTopic, tone },
      );
      onApplyDraft({
        title: res.title,
        excerpt: res.excerpt,
        body: res.body ?? res.markdown,
      });
      notify('AI article draft applied to editor.');
      onClose();
    } catch (err) {
      setStatusError(err instanceof ApiError ? err.firstError() : 'AI draft generation failed.');
    } finally {
      setBusy(null);
    }
  };

  const handleCorrect = async () => {
    if (!body.trim()) {
      setStatusError('Write some Markdown body text first before running copy-editing.');
      return;
    }
    setBusy('correct');
    setStatusError(null);
    try {
      const res = await api.post<{ corrected?: string; body?: string; markdown?: string }>(
        '/dashboard/editor/ai/correct',
        { content: body, markdown: body },
      );
      const next = res.corrected ?? res.body ?? res.markdown;
      if (next) {
        onApplyCorrection(next);
        notify('Grammar & structure improvements applied.');
        onClose();
      }
    } catch (err) {
      setStatusError(err instanceof ApiError ? err.firstError() : 'AI proofreading failed.');
    } finally {
      setBusy(null);
    }
  };

  const handleImagePrompt = async () => {
    setBusy('image-prompt');
    setStatusError(null);
    try {
      const res = await api.post<{ prompt?: string }>('/dashboard/editor/ai/image-prompt', {
        title: title || topic || 'Laravel Architecture Diagram',
        excerpt: body.slice(0, 400),
      });
      if (res.prompt) setImagePrompt(res.prompt);
    } catch (err) {
      setStatusError(err instanceof ApiError ? err.firstError() : 'Could not craft image prompt.');
    } finally {
      setBusy(null);
    }
  };

  const handleGenerateImage = async () => {
    if (!imagePrompt.trim()) {
      setStatusError('Provide an editorial image prompt first.');
      return;
    }
    setBusy('image');
    setStatusError(null);
    try {
      const res = await api.post<{ url?: string; markdown?: string }>('/dashboard/editor/ai/image', {
        prompt: imagePrompt.trim(),
      });
      const snippet = res.markdown ?? (res.url ? `\n\n![${title || 'Editorial illustration'}](${res.url})\n` : '');
      if (snippet) {
        onInsertMarkdown(snippet);
        notify('Generated editorial illustration inserted into Markdown.');
        onClose();
      }
    } catch (err) {
      setStatusError(err instanceof ApiError ? err.firstError() : 'Image generation failed.');
    } finally {
      setBusy(null);
    }
  };

  const aiReady = Boolean(caps?.enabled || caps?.text_ready);

  return (
    <Modal open={open} onClose={onClose} title="AI Editorial Co-Author" maxWidth="lg">
      <div className="space-y-4">
        <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] px-3.5 py-2.5 text-xs">
          <span className="flex items-center gap-1.5 font-medium text-[var(--text-primary)]">
            <Sparkles className="h-3.5 w-3.5 text-[var(--accent)]" />
            Laravel AI SDK Studio
          </span>
          <Badge tone={aiReady ? 'emerald' : 'amber'}>
            {aiReady ? `Provider Ready (${caps?.provider ?? 'configured'})` : 'Provider Not Configured'}
          </Badge>
        </div>

        {!aiReady && (
          <Alert tone="warning" title="Zero-Simulation AI Guard">
            Configure a real AI provider API key in <strong>AI &amp; Telegram</strong> automation settings or{' '}
            <code className="font-mono">.env</code> to activate live text &amp; image generation.
          </Alert>
        )}

        {statusError && <Alert tone="danger">{statusError}</Alert>}

        <div className="space-y-3 rounded-lg border border-[var(--border-hairline)] p-4">
          <p className="font-mono text-[11px] font-semibold uppercase tracking-wider text-[var(--text-muted)]">
            1. Draft Technical Article
          </p>
          <input
            value={topic}
            onChange={(e) => setTopic(e.target.value)}
            placeholder={title || 'e.g. Zero-Downtime MySQL Migrations in High-Traffic Laravel Apps'}
            className="df-input text-xs"
          />
          <div className="flex flex-wrap items-center justify-between gap-2">
            <select
              value={tone}
              onChange={(e) => setTone(e.target.value as typeof tone)}
              aria-label="Draft writing tone"
              className="df-input w-44 py-1.5 text-xs"
            >
              <option value="technical">Deep Technical</option>
              <option value="executive">Principal / Executive</option>
              <option value="tutorial">Hands-On Guide</option>
            </select>
            <Button type="button" size="sm" variant="primary" loading={busy === 'generate'} onClick={() => void handleGenerate()}>
              <Wand2 className="h-3.5 w-3.5" /> Generate Draft
            </Button>
          </div>
        </div>

        <div className="flex items-center justify-between gap-3 rounded-lg border border-[var(--border-hairline)] p-4">
          <div>
            <p className="text-xs font-semibold text-[var(--text-primary)]">2. Technical Copy-Edit &amp; Grammar Polish</p>
            <p className="mt-0.5 text-[11px] text-[var(--text-secondary)]">
              Tighten prose clarity and Markdown structure without altering your code blocks.
            </p>
          </div>
          <Button type="button" size="sm" variant="secondary" loading={busy === 'correct'} onClick={() => void handleCorrect()}>
            Polish Body
          </Button>
        </div>

        <div className="space-y-2.5 rounded-lg border border-[var(--border-hairline)] p-4">
          <div className="flex items-center justify-between gap-2">
            <p className="font-mono text-[11px] font-semibold uppercase tracking-wider text-[var(--text-muted)]">
              3. Editorial Diagram / Illustration
            </p>
            <Button type="button" size="sm" variant="ghost" loading={busy === 'image-prompt'} onClick={() => void handleImagePrompt()}>
              Suggest Prompt
            </Button>
          </div>
          <textarea
            rows={2}
            value={imagePrompt}
            onChange={(e) => setImagePrompt(e.target.value)}
            placeholder="Minimalist architectural blueprint showing Laravel API workers and Redis queue..."
            className="df-input text-xs"
          />
          <div className="flex justify-end">
            <Button type="button" size="sm" variant="secondary" loading={busy === 'image'} onClick={() => void handleGenerateImage()}>
              <ImageIcon className="h-3.5 w-3.5" /> Generate &amp; Insert Image
            </Button>
          </div>
        </div>
      </div>
    </Modal>
  );
}
