<?php

declare(strict_types=1);

namespace Beziworld\Ups\Data;

/**
 * Trade document uploaded to UPS Forms History (Paperless Invoice).
 */
final readonly class PaperlessDocument
{
    public const string AUTHORIZATION_FORM = '001';

    public const string COMMERCIAL_INVOICE = '002';

    public const string CERTIFICATE_OF_ORIGIN = '003';

    public const string EXPORT_ACCOMPANYING_DOCUMENT = '004';

    public const string EXPORT_LICENSE = '005';

    public const string IMPORT_PERMIT = '006';

    public const string USMCA = '007';

    public const string OTHER = '008';

    public const string POWER_OF_ATTORNEY = '009';

    public const string PACKING_LIST = '010';

    public const string SED = '011';

    public const string SHIPPERS_LETTER_OF_INSTRUCTION = '012';

    public const string DECLARATION = '013';

    /**
     * @param string $content Raw file contents (at most 10 MB); encoded to base64 when sent.
     * @param string $format bmp, doc, docx, gif, jpg, pdf, png, rtf, tif, txt, xls or xlsx.
     * @param string $type Document type code, see the class constants.
     */
    public function __construct(
        public string $fileName,
        public string $content,
        public string $format = 'pdf',
        public string $type = self::COMMERCIAL_INVOICE,
    ) {}

    public static function fromPath(string $path, string $type = self::COMMERCIAL_INVOICE): self
    {
        $content = is_file($path) ? file_get_contents($path) : false;

        if ($content === false) {
            throw new \InvalidArgumentException(sprintf('Cannot read the document "%s".', $path));
        }

        return new self(basename($path), $content, strtolower(pathinfo($path, PATHINFO_EXTENSION)), $type);
    }
}
