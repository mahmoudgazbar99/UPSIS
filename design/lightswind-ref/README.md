# Lightswind UI reference (student portal)

Installed with:

```bash
npx lightswind@latest init
npx lightswind@latest theme   # 4 = Emerald
```

Source: https://github.com/codewithMUHILAN/Lightswind-UI-Library

This folder holds the React/Tailwind component source for design reference.
The live PHP UI ports the Emerald look into:

- `public/assets/student-lightswind.css`
- `public/assets/student-theme.css`
- `public/assets/admissions-lightswind.css` (admissions + candidate portal)
- `public/assets/landing.css` (préinscription grain-carousel section)
- `application/support/student_theme.php` (View Transition `circle-spread`)

Best matches used for the student account:

| Concern | Lightswind component | Applied as |
|---|---|---|
| Sidebar | `sidebar` | Desktop fixed nav + mobile drawer |
| Dark/light | `toggle-theme` (`circle-spread`) | Student theme button |
| Cards | `card` / glowing hover | Sheet + nav cards + contacts |
| Tables | `table` | Sticky emerald header, hover, zebra |
| Text | muted/primarylw hierarchy | Leads, titles, menu labels |

Admissions / landing ports:

| Concern | Lightswind component | Applied as |
|---|---|---|
| Carousel | `grain-carousel` / `3d-image-slider` | Landing `#preinscription` slideshow |
| CTA | `liquid-glass-button` (emerald) | Préinscription + landing CTA |
| Progress | `progress` / step chips | Candidate portal tracker |
| Glass cards | `liquid-glass-card` | Preinscription form + portal panels |
| Badges | `liquid-glass-badge` | Status chips (admin + candidate) |
