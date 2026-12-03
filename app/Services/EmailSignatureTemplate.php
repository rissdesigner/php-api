<?php

namespace App\Services;

use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

class EmailSignatureTemplate
{
    public function __construct(private EmailHtmlSanitizer $html) {}

    public function render(User $user): ?string
    {
        $user->loadMissing('company');

        $previous = app()->getLocale();
        app()->setLocale($user->language?->locale() ?? 'en');

        try {
            $html = implode('', $this->lines($user));
        } finally {
            app()->setLocale($previous);
        }

        return $this->html->cleanOrNull($html);
    }

    /**
     * @return list<string>
     */
    private function lines(User $user): array
    {
        $lines = [
            $this->strong($user->name),
            $this->text($user->job_title),
            $this->mailto($user->email),
        ];

        $company = $user->company;

        if ($company instanceof Company) {
            array_push(
                $lines,
                $this->strong($company->name),
                $this->labeled(__('Phone'), $company->phone),
                $this->mailto($company->email),
                $this->logo($company),
            );
        }

        return array_values(array_filter($lines));
    }

    private function strong(?string $value): ?string
    {
        $value = $this->plain($value);

        return $value === null ? null : '<p><strong>'.$value.'</strong></p>';
    }

    private function text(?string $value): ?string
    {
        $value = $this->plain($value);

        return $value === null ? null : '<p>'.$value.'</p>';
    }

    private function labeled(string $label, ?string $value): ?string
    {
        $value = $this->plain($value);

        return $value === null ? null : '<p>'.e($label).': '.$value.'</p>';
    }

    private function mailto(?string $email): ?string
    {
        $email = $this->plain($email);

        if ($email === null) {
            return null;
        }

        return '<p><a href="mailto:'.$email.'">'.$email.'</a></p>';
    }

    /**
     * Points saved signatures at the company's current logo, or takes it out when the company has none.
     * Only the logo tag changes; the previous file stays because emails already sent still show it.
     */
    public function replaceLogo(Company $company, string $previousImage): void
    {
        $needle = preg_match('#\Ahttps?://#i', $previousImage) === 1 ? $previousImage : '/'.ltrim($previousImage, '/');

        // Matching the end of the src also finds signatures saved under another APP_URL.
        $pattern = '/<img\b[^>]*\ssrc="[^"]*'.preg_quote($needle, '/').'"[^>]*>/i';
        $logo = $this->logoImage($company) ?? '';

        User::query()
            ->where('email_signature', 'like', '%'.$needle.'%')
            ->lazyById()
            ->each(function (User $user) use ($pattern, $logo): void {
                $signature = (string) $user->email_signature;
                $replaced = preg_replace_callback($pattern, fn (): string => $logo, $signature);

                if (! is_string($replaced) || $replaced === $signature) {
                    return;
                }

                // The paragraph that only held the removed logo would stay as an empty <p></p>.
                $replaced = preg_replace('#<p>\s*</p>#i', '', $replaced) ?? $replaced;
                $user->update(['email_signature' => $this->html->cleanOrNull($replaced)]);
            });
    }

    private function logo(Company $company): ?string
    {
        $image = $this->logoImage($company);

        return $image === null ? null : '<p>'.$image.'</p>';
    }

    /**
     * Carries the natural width and height; the sanitizer scales them down to the signature limit.
     */
    private function logoImage(Company $company): ?string
    {
        $url = $this->publicImageUrl($company->image);

        if ($url === null) {
            return null;
        }

        $size = $this->naturalSize((string) $company->image);
        $dimensions = $size === null ? '' : ' width="'.$size[0].'" height="'.$size[1].'"';

        return '<img src="'.e($url).'" alt="'.($this->plain($company->name) ?? '').'"'.$dimensions.'>';
    }

    /**
     * @return array{int, int}|null
     */
    private function naturalSize(string $path): ?array
    {
        $disk = Storage::disk('public');
        $path = ltrim(trim($path), '/');

        if (preg_match('#\Ahttps?://#i', $path) === 1 || ! $disk->exists($path)) {
            return null;
        }

        $size = @getimagesize($disk->path($path));

        return $size === false || $size[0] < 1 || $size[1] < 1 ? null : [$size[0], $size[1]];
    }

    private function plain(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : e($value);
    }

    /**
     * Public disk URL, the same absolute http(s) address used for a stored company image.
     */
    private function publicImageUrl(?string $path): ?string
    {
        $path = trim((string) $path);

        if ($path === '') {
            return null;
        }

        if (preg_match('#\Ahttps?://#i', $path) === 1) {
            return $path;
        }

        $url = Storage::disk('public')->url(ltrim($path, '/'));

        return preg_match('#\Ahttps?://#i', $url) === 1 ? $url : null;
    }
}
