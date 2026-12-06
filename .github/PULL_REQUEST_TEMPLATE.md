## Summary

- What changed and why?

## Quality & Security Checklist

- [ ] `vendor/bin/pint --parallel --test` passes (including `⚡` Livewire SFCs)
- [ ] `vendor/bin/phpstan analyse --memory-limit=1G --no-progress` passes at Level 7
- [ ] `npm run build` succeeds with clean production bundle split
- [ ] `php artisan test --compact` passes with zero regressions
- [ ] No hardcoded secrets, mock/simulated payment paths, or unescaped user HTML introduced
- [ ] Backward-compatible migrations (no destructive drop/rename in a single release)
