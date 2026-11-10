# Design decisions

The system supports a dark theme (default, Relata gold) and a light theme (warm chalk / stone with matte gold). Colours live only in `resources/css/tokens.css`.

## Relata theme tokens

| Role | Dark (default) | Light |
|---|---|---|
| Main background | `#0B0C0C` | `#FDFDFB` |
| Surface / cards | `#191A1B` | `#F4F3EE` |
| Surface raised | `#2A2C2E` | `#EBE9E1` |
| Input fill | `#0B0C0C` | `#FFFFFF` |
| Primary text | `#FFFDF7` | `#1C1D1F` |
| Secondary text | `#C7C7C2` | `#4A4E56` |
| Muted / helper text | `#9E9E9E` | `#60646C` |
| Brand accent | `#E6C85C` | `#D1B03B` |
| Accent hover / pressed | `#D4B855` / `#B99A3E` | `#C4A432` / `#A88C2E` |
| Borders / dividers | `#2C2E30` | `#E2E0D5` |

- Primary button text on gold uses near-black (`--on-accent: #1C1D1F`), never cream on gold.
- Gold is reserved for CTAs and input focus. Default borders stay neutral; they are decorative low-contrast edges, not the accessibility contrast target.
- The sidebar stays dark in both themes so navigation labels stay on one background. Section labels use `--sidebar-label` and items use `--sidebar-item`. Neither value is dimmed with opacity.
- Text colours are `--text`, `--text-secondary`, and `--text-muted`. `--text-muted` is the dimmest text allowed for helper copy.
- Focus: buttons keep a visible `--focus-ring`. Form inputs use a smooth border transition to `--accent` without a heavy outline.
- Buttons use `<x-button>` and `resources/css/components/buttons.css`. One primary button per page area. Save is primary, Save & New is secondary, Cancel is ghost. Danger is only for destructive actions and sits apart from the primary action.
- Email HTML in `resources/views/vendor/mail` keeps literal colours because mail clients do not read CSS variables.
