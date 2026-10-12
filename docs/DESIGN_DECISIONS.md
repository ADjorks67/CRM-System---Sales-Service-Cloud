# Design decisions

The system supports a dark theme (default, gold accent) and a light theme (SRS navy/blue palette). Colours live only in `resources/css/tokens.css`.

- Dark theme keeps the existing obsidian background and gold accent. Primary button text on gold is near-black.
- Light theme uses the SRS palette: navy `#032d60`, blue `#0176d3`, page `#f3f3f3`, cards `#ffffff`, text `#181818`, muted `#3c3c3c`.
- The sidebar stays dark in both themes so navigation labels stay on one background. Section labels use `--sidebar-label` and items use `--sidebar-item`. Neither value is dimmed with opacity.
- Text colours are `--text`, `--text-secondary`, and `--text-muted`. `--text-muted` is the dimmest text allowed.
- Focus rings use `--focus-ring` at 3px with a 2px offset. A 2px page-coloured gap sits between a gold or blue button and the ring so the ring is visible against both the control and the page.
- Buttons use `<x-button>` and `resources/css/components/buttons.css`. One primary button per page area. Save is primary, Save & New is secondary, Cancel is ghost. Danger is only for destructive actions and sits apart from the primary action.
- Email HTML in `resources/views/vendor/mail` keeps literal colours because mail clients do not read CSS variables.
