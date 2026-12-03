<?php

namespace App\Http\Requests;

use App\Enums\EmailDocumentType;
use App\Services\Email\InlineImages;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class EmailStoreRequest extends FormRequest
{
    // Characters of message text. Images pasted into the body are measured as bytes, with the attachments.
    private const BODY_TEXT_MAX = 200000;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $maxRecipients = (int) config('email.max_recipients');
        $extensions = implode(',', config('email.allowed_extensions'));

        return [
            'documentable_type' => [
                'nullable',
                'string',
                Rule::in(EmailDocumentType::aliases()),
                'required_with:documentable_id',
            ],
            'documentable_id' => ['nullable', 'integer', 'min:1', 'required_with:documentable_type'],
            'attach_document_pdf' => ['sometimes', 'boolean'],
            // The email this one was cloned or resent from.
            'parent_id' => ['nullable', 'integer', 'min:1', 'exists:emails,id', 'required_if_accepted:resend'],
            // A resend marks a failed parent as resend; a clone only keeps the reference.
            'resend' => ['sometimes', 'boolean'],
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:'.$this->maxBodyLength()],
            // strict rejects quoted local parts, comments and IP domains: they break the comma-separated storage or the mailer.
            'to' => ['required', 'array', 'min:1', 'max:'.$maxRecipients],
            'to.*' => ['required', 'string', 'email:strict', 'max:255', 'distinct'],
            'bcc' => ['sometimes', 'array', 'max:'.$maxRecipients],
            'bcc.*' => ['required', 'string', 'email:strict', 'max:255', 'distinct'],
            'attachments' => ['sometimes', 'array', 'max:'.(int) config('email.max_attachments')],
            'attachments.*' => [
                'file',
                'max:'.(int) config('email.max_attachment_kilobytes'),
                'mimes:'.$extensions,
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $this->validateBodyText($validator);
            $this->validateRecipientCount($validator);
            $this->validateTotalSize($validator);
        });
    }

    /**
     * The text limit plus room for inline images up to the total attachment size, base64-encoded (4/3 larger).
     */
    private function maxBodyLength(): int
    {
        return self::BODY_TEXT_MAX + (int) ceil((int) config('email.max_total_kilobytes') * 1024 * 4 / 3);
    }

    private function validateBodyText(Validator $validator): void
    {
        $text = InlineImages::withoutData((string) $this->input('body', ''));

        if (mb_strlen($text) > self::BODY_TEXT_MAX) {
            $validator->errors()->add('body', __('validation.max.string', [
                'attribute' => 'body',
                'max' => self::BODY_TEXT_MAX,
            ]));
        }
    }

    private function validateRecipientCount(Validator $validator): void
    {
        $max = (int) config('email.max_recipients');
        $total = count($this->input('to', [])) + count($this->input('bcc', []));

        if ($total > $max) {
            $validator->errors()->add(
                'to',
                __('The number of recipients must not exceed :max.', ['max' => $max])
            );
        }
    }

    private function validateTotalSize(Validator $validator): void
    {
        $bytes = 0;

        foreach ($this->file('attachments', []) ?: [] as $file) {
            if ($file instanceof UploadedFile) {
                $bytes += (int) $file->getSize();
            }
        }

        $maxKilobytes = (int) config('email.max_total_kilobytes');

        if ($bytes > $maxKilobytes * 1024) {
            $validator->errors()->add('attachments', __('The total size of the attachments must not exceed :max MB.', [
                'max' => (int) round($maxKilobytes / 1024),
            ]));
        }
    }
}
