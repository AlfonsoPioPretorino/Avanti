# Demo images

Optional pictures for `DemoSeeder` (`php artisan db:seed --class=DemoSeeder` or `composer demo`).
Put them in a folder named after the shop slug; every file is optional:

```
database/seeders/demo-images/
  barberia-garganica/
    logo.jpg                 square works best (shown 56–96 px)
    cover.jpg                wide, e.g. 1600×600
    gallery-1.jpg … gallery-10.jpg   sorted by name, max 10
    staff-owner.jpg          the owner (square face crop)
    staff-collaborator.jpg   the collaborator
```

Formats: jpg, jpeg, png, webp; keep them under ~3000 px per side (they are resized to WebP like uploads).
Only empty slots are filled: to swap an image, remove it in the shop settings (or run `composer demo`) and seed again.

Shop slugs: `barberia-del-naviglio`, `centro-estetico-iris`, `barberia-garganica`, `parrucchiera-stella`, `nail-studio-aurora`, `fisioterapia-del-gargano`, `hair-lab-apricena`, `centro-estetico-varano`.

The image folders are **git-ignored** (`.gitignore`): pictures stay on your machine, only this README is
committed. Use only pictures you are allowed to use, and no photos of real people without their consent.
