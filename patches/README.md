# Composer Patches

There are no patches at the moment. The three that were here brought fixes from newer
Laravel versions to Laravel 11, and Laravel 12.78 contains all of them.

To add one, put the file in this folder, list it under `extra.patches` in
`composer.json` with its SHA-256, and run `composer patches-relock`.
The production image build copies this folder, so keep it.
