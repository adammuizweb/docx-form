<?php
declare(strict_types=1);

const DXF_DOCX_MAX_ARCHIVE_BYTES = 20971520;
const DXF_DOCX_MAX_ENTRY_BYTES = 20971520;
const DXF_DOCX_MAX_TOTAL_BYTES = 104857600;
const DXF_DOCX_MAX_ENTRIES = 2000;

function dxf_zip_central_flags(string $path): array
{
    $size = filesize($path);
    if ($size === false || $size < 22) throw new DomainException('The DOCX ZIP structure is incomplete.');
    $stream = fopen($path, 'rb');
    if ($stream === false) throw new DomainException('The DOCX could not be opened.');
    $window = min($size, 65557);
    fseek($stream, $size - $window);
    $tail = (string)fread($stream, $window);
    $eocd = strrpos($tail, "PK\x05\x06");
    if ($eocd === false || strlen($tail) - $eocd < 22) { fclose($stream); throw new DomainException('The DOCX ZIP directory is missing.'); }
    $record = unpack('vdisk/vstart/vdisk_entries/ventries/Vsize/Voffset/vcomment', substr($tail, $eocd + 4, 18));
    if (!is_array($record) || $record['disk'] !== 0 || $record['start'] !== 0 || $record['disk_entries'] !== $record['entries']
        || $record['entries'] === 0xffff || $record['size'] === 0xffffffff || $record['offset'] === 0xffffffff) {
        fclose($stream); throw new DomainException('Multi-disk and ZIP64 DOCX archives are not supported.');
    }
    if ($record['entries'] < 1 || $record['entries'] > DXF_DOCX_MAX_ENTRIES || $record['offset'] + $record['size'] > $size) {
        fclose($stream); throw new DomainException('The DOCX ZIP directory exceeds safety limits.');
    }
    $eocdOffset = $size - $window + $eocd;
    if ($eocdOffset + 22 + $record['comment'] !== $size || $record['offset'] + $record['size'] !== $eocdOffset) {
        fclose($stream); throw new DomainException('The DOCX ZIP has unsupported prefixed or trailing data.');
    }
    fseek($stream, $record['offset']);
    $flags = [];
    for ($index = 0; $index < $record['entries']; $index++) {
        $header = (string)fread($stream, 46);
        if (strlen($header) !== 46 || substr($header, 0, 4) !== "PK\x01\x02") { fclose($stream); throw new DomainException('The DOCX ZIP directory is malformed.'); }
        $data = unpack('vversion_made/vversion_needed/vflags/vmethod/vtime/vdate/Vcrc/Vcompressed/Vsize/vname/vextra/vcomment/vdisk/vinternal/Vexternal/Vlocal', substr($header, 4));
        if (!is_array($data) || $data['name'] < 1 || $data['name'] > 1024 || $data['extra'] > 65535 || $data['comment'] > 65535) {
            fclose($stream); throw new DomainException('The DOCX ZIP entry metadata is invalid.');
        }
        $name = (string)fread($stream, $data['name']);
        if (strlen($name) !== $data['name']) { fclose($stream); throw new DomainException('The DOCX ZIP entry name is incomplete.'); }
        fseek($stream, $data['extra'] + $data['comment'], SEEK_CUR);
        $flags[] = ['name' => $name, 'flags' => $data['flags'], 'method' => $data['method'], 'local' => $data['local']];
    }
    foreach ($flags as $entry) {
        if ($entry['local'] + 30 > $record['offset']) { fclose($stream); throw new DomainException('A DOCX local ZIP header is outside the data region.'); }
        fseek($stream, $entry['local']);
        $header = (string)fread($stream, 30);
        if (strlen($header) !== 30 || substr($header, 0, 4) !== "PK\x03\x04") { fclose($stream); throw new DomainException('A DOCX local ZIP header is malformed.'); }
        $local = unpack('vversion/vflags/vmethod/vtime/vdate/Vcrc/Vcompressed/Vsize/vname/vextra', substr($header, 4));
        if (!is_array($local) || $local['name'] < 1 || $local['name'] > 1024 || $local['flags'] !== $entry['flags'] || $local['method'] !== $entry['method']) {
            fclose($stream); throw new DomainException('DOCX local and central ZIP metadata differ.');
        }
        $localName = (string)fread($stream, $local['name']);
        if ($localName !== $entry['name'] || $entry['local'] + 30 + $local['name'] + $local['extra'] > $record['offset']) {
            fclose($stream); throw new DomainException('A DOCX local ZIP entry is inconsistent.');
        }
    }
    fclose($stream);
    return $flags;
}

function dxf_zip_name_is_safe(string $name): bool
{
    if ($name === '' || strlen($name) > 1024 || str_contains($name, "\0") || str_contains($name, '\\') || str_starts_with($name, '/')) return false;
    $trimmed = rtrim($name, '/');
    if ($trimmed === '') return false;
    foreach (explode('/', $trimmed) as $segment) if ($segment === '' || $segment === '.' || $segment === '..') return false;
    return preg_match('//u', $name) === 1;
}

function dxf_xml_document(string $xml, string $entry): DOMDocument
{
    if ($xml === '' || strlen($xml) > DXF_DOCX_MAX_ENTRY_BYTES || str_contains($xml, "\0") || preg_match('//u', $xml) !== 1
        || str_starts_with($xml, "\xEF\xBB\xBF") || preg_match('/\A\x{FEFF}/u', $xml)
        || preg_match('/<\?xml[^?]*\bencoding\s*=\s*[\'\"](?!UTF-8[\'\"])[^\'\"]+[\'\"]/i', substr($xml, 0, 512))
        || stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
        throw new DomainException('Only bounded UTF-8 XML without DTDs or entities is supported in ' . $entry . '.');
    }
    $previous = libxml_use_internal_errors(true);
    $document = new DOMDocument();
    $loaded = $document->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS | LIBXML_COMPACT);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    if (!$loaded || $document->documentElement === null || ($document->encoding !== null && strcasecmp($document->encoding, 'UTF-8') !== 0)
        || $document->doctype !== null || $document->getElementsByTagName('*')->length > 200000) throw new DomainException('Malformed or excessive XML in ' . $entry . '.');
    $pending = [$document];
    while (($node = array_pop($pending)) instanceof DOMNode) {
        if ($node instanceof DOMEntityReference || $node->nodeType === XML_ENTITY_NODE || $node->nodeType === XML_DOCUMENT_TYPE_NODE) throw new DomainException('XML entity nodes are not supported in ' . $entry . '.');
        for ($child = $node->firstChild; $child !== null; $child = $child->nextSibling) $pending[] = $child;
    }
    return $document;
}

function dxf_validate_docx(string $path, ?array $descriptor = null): array
{
    if (!class_exists('ZipArchive')) throw new RuntimeException('ZipArchive is required.');
    if (is_link($path) || !is_file($path) || !is_readable($path)) throw new DomainException('The DOCX upload is unavailable.');
    $archiveSize = filesize($path);
    if ($archiveSize === false || $archiveSize < 22 || $archiveSize > DXF_DOCX_MAX_ARCHIVE_BYTES) throw new DomainException('The DOCX must not exceed 20 MiB.');
    $central = dxf_zip_central_flags($path);
    $zip = new ZipArchive();
    if ($zip->open($path, ZipArchive::RDONLY) !== true) throw new DomainException('The uploaded file is not a readable DOCX ZIP package.');
    try {
        if ($zip->numFiles !== count($central) || $zip->numFiles > DXF_DOCX_MAX_ENTRIES) throw new DomainException('The DOCX ZIP directory is inconsistent.');
        $names = $folded = [];
        $total = 0;
        $required = ['[Content_Types].xml' => false, '_rels/.rels' => false, 'word/document.xml' => false];
        foreach ($central as $index => $centralEntry) {
            $stat = $zip->statIndex($index, ZipArchive::FL_UNCHANGED);
            $name = $stat['name'] ?? null;
            if (!is_array($stat) || !is_string($name) || $name !== $centralEntry['name'] || !dxf_zip_name_is_safe($name)) throw new DomainException('The DOCX contains an unsafe ZIP entry.');
            $canonical = mb_strtolower($name, 'UTF-8');
            if (isset($folded[$canonical])) throw new DomainException('The DOCX contains duplicate or case-colliding ZIP entries.');
            $folded[$canonical] = true;
            if (($centralEntry['flags'] & 0x0041) !== 0) throw new DomainException('Encrypted DOCX entries are not supported.');
            if (!in_array((int)$centralEntry['method'], [0, 8], true)) throw new DomainException('The DOCX uses an unsupported ZIP compression method.');
            $entrySize = (int)($stat['size'] ?? -1);
            $compressed = (int)($stat['comp_size'] ?? -1);
            if ($entrySize < 0 || $compressed < 0 || $entrySize > DXF_DOCX_MAX_ENTRY_BYTES) throw new DomainException('A DOCX ZIP entry exceeds safety limits.');
            $total += $entrySize;
            if ($total > DXF_DOCX_MAX_TOTAL_BYTES || ($compressed === 0 && $entrySize > 0) || ($compressed > 0 && $entrySize / $compressed > 200)) throw new DomainException('The DOCX expanded size or compression ratio exceeds safety limits.');
            if (isset($required[$name])) $required[$name] = true;
            if (preg_match('~(?:^|/)(?:vbaProject\.bin|vbaData\.xml)$~i', $name)
                || preg_match('~^(?:word/)?(?:activeX|embeddings)/~i', $name)) throw new DomainException('Macros and embedded active content are not supported.');
            $names[] = $name;
        }
        if (in_array(false, $required, true)) throw new DomainException('The DOCX package is missing required Word parts.');

        $xmlParts = [];
        foreach ($names as $name) {
            if (!str_ends_with(strtolower($name), '.xml') && !str_ends_with(strtolower($name), '.rels')) continue;
            $xml = $zip->getFromName($name, 0, ZipArchive::FL_UNCHANGED);
            if (!is_string($xml)) throw new DomainException('A DOCX XML part could not be read.');
            $document = dxf_xml_document($xml, $name);
            if (str_ends_with(strtolower($name), '.rels')) {
                foreach ($document->getElementsByTagNameNS('*', 'Relationship') as $relationship) {
                    if (strcasecmp($relationship->getAttribute('TargetMode'), 'External') === 0) throw new DomainException('External DOCX relationships are not supported.');
                    if (preg_match('~/(?:attachedTemplate|oleObject|package|control|externalLink|customXml)$~i', $relationship->getAttribute('Type'))) throw new DomainException('Active or externally bound DOCX relationship types are not supported.');
                    $target = $relationship->getAttribute('Target');
                    $decodedTarget = rawurldecode($target);
                    if ($target === '' || preg_match('/[\x00-\x1F\x7F]/', $decodedTarget) || str_contains($decodedTarget, '\\')
                        || str_starts_with($decodedTarget, '/') || str_contains($decodedTarget, '://') || str_contains(explode('/', $decodedTarget, 2)[0], ':')
                        || preg_match('~(?:^|/)\.\.(?:/|$)~', $decodedTarget)) throw new DomainException('A DOCX relationship target is unsafe.');
                }
            }
            foreach (['altChunk','oleObject','object','control','fldSimple','fldChar','instrText','dataBinding','attachedTemplate','ddeLink','ddeItem','customXml'] as $forbidden) {
                if ($document->getElementsByTagNameNS('*', $forbidden)->length > 0) throw new DomainException('The DOCX contains unsupported fields, bindings, or active content.');
            }
            $xmlParts[$name] = $document;
        }
        $contentTypes = $zip->getFromName('[Content_Types].xml');
        if (!is_string($contentTypes) || stripos($contentTypes, 'macroEnabled') !== false || stripos($contentTypes, 'vbaProject') !== false) throw new DomainException('Macro-enabled DOCX content types are not supported.');

        if ($descriptor !== null) {
            $descriptor = dxf_descriptor_validate($descriptor);
            $declared = array_fill_keys(array_column($descriptor['fields'], 'token'), false);
            foreach ($xmlParts as $name => $document) {
                if (preg_match('~\Aword/(?:document|header[0-9]+|footer[0-9]+|footnotes|endnotes|comments)\.xml\z~', $name) !== 1) continue;
                $xpath = new DOMXPath($document);
                $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
                foreach ($xpath->query('//w:p') ?: [] as $paragraph) {
                    $text = '';
                    foreach ($xpath->query('.//w:t', $paragraph) ?: [] as $node) $text .= $node->textContent;
                    if (str_contains($text, '{{') || str_contains($text, '}}')) {
                        preg_match_all('/\{\{[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*){0,5}\}\}/', $text, $matches);
                        $stripped = preg_replace('/\{\{[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*){0,5}\}\}/', '', $text) ?? $text;
                        if (str_contains($stripped, '{{') || str_contains($stripped, '}}')) throw new DomainException('The DOCX contains a malformed placeholder.');
                        foreach ($matches[0] as $token) {
                            if (!array_key_exists($token, $declared)) throw new DomainException('The DOCX contains a placeholder not declared by the descriptor.');
                            $declared[$token] = true;
                        }
                    }
                }
            }
            if (in_array(false, $declared, true)) throw new DomainException('Every descriptor token must appear in the DOCX.');
        }
        return ['sha256' => hash_file('sha256', $path), 'size' => $archiveSize, 'entries' => count($names), 'expanded_size' => $total];
    } finally {
        $zip->close();
    }
}

function dxf_replace_paragraph_tokens(DOMXPath $xpath, DOMNode $paragraph, array $values): int
{
    $nodes = [];
    $text = '';
    foreach ($xpath->query('.//w:t', $paragraph) ?: [] as $node) {
        if (!$node instanceof DOMElement) continue;
        $start = strlen($text);
        $text .= $node->textContent;
        $nodes[] = ['node' => $node, 'start' => $start, 'end' => strlen($text)];
    }
    if ($nodes === [] || preg_match_all('/\{\{[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*){0,5}\}\}/', $text, $matches, PREG_OFFSET_CAPTURE) < 1) return 0;
    $replacements = 0;
    foreach (array_reverse($matches[0]) as [$token, $offset]) {
        if (!array_key_exists($token, $values)) continue;
        $endOffset = $offset + strlen($token);
        $startIndex = $endIndex = null;
        foreach ($nodes as $index => $item) {
            if ($startIndex === null && $offset >= $item['start'] && $offset < $item['end']) $startIndex = $index;
            if ($endOffset > $item['start'] && $endOffset <= $item['end']) { $endIndex = $index; break; }
        }
        if ($startIndex === null || $endIndex === null) continue;
        $startNode = $nodes[$startIndex]['node'];
        $endNode = $nodes[$endIndex]['node'];
        $startLocal = $offset - $nodes[$startIndex]['start'];
        $endLocal = $endOffset - $nodes[$endIndex]['start'];
        $prefix = substr($startNode->textContent, 0, $startLocal);
        $suffix = substr($endNode->textContent, $endLocal);
        if ($startIndex === $endIndex) {
            dxf_set_word_text($startNode, $prefix . (string)$values[$token] . $suffix);
        } else {
            dxf_set_word_text($startNode, $prefix . (string)$values[$token]);
            for ($index = $startIndex + 1; $index < $endIndex; $index++) dxf_set_word_text($nodes[$index]['node'], '');
            dxf_set_word_text($endNode, $suffix);
        }
        $replacements++;
    }
    return $replacements;
}

function dxf_set_word_text(DOMElement $element, string $value): void
{
    // A newline inside w:t is not a Word line break; it must be a sibling w:br.
    $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $value));
    $write = static function (DOMElement $text, string $line): void {
        $text->textContent = $line;
        if ($line !== trim($line, " \t")) {
            $text->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
        } else {
            $text->removeAttributeNS('http://www.w3.org/XML/1998/namespace', 'space');
        }
    };
    $write($element, array_shift($lines));
    $previous = $element;
    $parent = $element->parentNode;
    if ($parent === null) return;
    foreach ($lines as $line) {
        $break = $element->ownerDocument->createElementNS($element->namespaceURI, 'w:br');
        $parent->insertBefore($break, $previous->nextSibling);
        $text = $element->ownerDocument->createElementNS($element->namespaceURI, 'w:t');
        $write($text, $line);
        $parent->insertBefore($text, $break->nextSibling);
        $previous = $text;
    }
}

/** Wrap a ruled-table line conservatively so Word does not wrap inside one underlined row. */
function dxf_estimated_text_width(string $text): float
{
    $width = 0.0;
    foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $char) {
        if ($char === ' ' || $char === "\t") $width += 0.28;
        elseif (str_contains('WM@', $char)) $width += 0.96;
        elseif (str_contains('mw', $char)) $width += 0.8;
        elseif (str_contains('ilI.,:;!|', $char)) $width += 0.3;
        elseif (preg_match('/[A-Z]/', $char)) $width += 0.7;
        elseif (preg_match('/[a-z0-9]/', $char)) $width += 0.53;
        else $width += mb_strwidth($char, 'UTF-8') > 1 ? 1.0 : 0.6;
    }
    return $width;
}

function dxf_wrap_ruled_line(string $line, float $limit): array
{
    if ($line === '') return [''];
    $wrapped = [];
    $current = '';
    foreach (preg_split('/(?<=\s)|(?=\s)/u', $line, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
        $candidate = $current . $part;
        if ($current !== '' && dxf_estimated_text_width($candidate) > $limit) {
            $wrapped[] = rtrim($current);
            $current = ltrim($part);
        } else {
            $current = $candidate;
        }
        while (dxf_estimated_text_width($current) > $limit) {
            $cut = 0;
            while ($cut < mb_strlen($current, 'UTF-8')
                && dxf_estimated_text_width(mb_substr($current, 0, $cut + 1, 'UTF-8')) <= $limit) $cut++;
            $wrapped[] = mb_substr($current, 0, max(1, $cut), 'UTF-8');
            $current = mb_substr($current, max(1, $cut), null, 'UTF-8');
        }
    }
    $wrapped[] = $current;
    return $wrapped;
}

/** Put textarea lines into an existing one-column ruled table, when the template provides blank rows. */
function dxf_fill_ruled_table_lines(DOMXPath $xpath, DOMNode $paragraph, array $values): array
{
    $cell = $paragraph->parentNode;
    $row = $cell?->parentNode;
    $table = $row?->parentNode;
    if (!$cell instanceof DOMElement || $cell->localName !== 'tc'
        || !$row instanceof DOMElement || $row->localName !== 'tr'
        || !$table instanceof DOMElement || $table->localName !== 'tbl') return $values;
    $rows = $xpath->query('./w:tr', $table);
    if ($rows === false || $rows->length < 2 || !$rows->item(0)->isSameNode($row)
        || $xpath->query('./w:tc', $row)?->length !== 1) return $values;

    $token = trim($paragraph->textContent);
    if (!array_key_exists($token, $values)) return $values;
    $grid = $xpath->query('./w:tblGrid/w:gridCol', $table)?->item(0);
    $font = $xpath->query('./w:pPr/w:rPr/w:sz', $paragraph)?->item(0);
    $widthTwips = $grid instanceof DOMElement ? (int)$grid->getAttributeNS($paragraph->namespaceURI, 'w') : 0;
    $fontHalfPoints = $font instanceof DOMElement ? (int)$font->getAttributeNS($paragraph->namespaceURI, 'val') : 0;
    $limit = $widthTwips > 0 && $fontHalfPoints > 0
        ? max(10.0, min(100.0, ((($widthTwips / 20) - 24) / ($fontHalfPoints / 2)) * 0.9))
        : 0.0;
    $lines = [];
    foreach (explode("\n", str_replace(["\r\n", "\r"], "\n", (string)$values[$token])) as $manualLine) {
        array_push($lines, ...($limit > 0 ? dxf_wrap_ruled_line($manualLine, $limit) : [$manualLine]));
    }
    if (count($lines) < 2 || count($lines) > $rows->length) return $values;
    $targets = [];
    for ($index = 1; $index < $rows->length; $index++) {
        $nextRow = $rows->item($index);
        if (!$nextRow instanceof DOMElement || $xpath->query('./w:tc', $nextRow)?->length !== 1) return $values;
        $nextParagraph = $xpath->query('./w:tc/w:p', $nextRow)?->item(0);
        if (!$nextParagraph instanceof DOMElement || trim($nextRow->textContent) !== '') return $values;
        $targets[] = $nextParagraph;
    }
    foreach (array_slice($lines, 1) as $index => $line) {
        $run = $paragraph->ownerDocument->createElementNS($paragraph->namespaceURI, 'w:r');
        $text = $paragraph->ownerDocument->createElementNS($paragraph->namespaceURI, 'w:t');
        dxf_set_word_text($text, $line);
        $run->appendChild($text);
        $targets[$index]->appendChild($run);
    }
    $values[$token] = $lines[0];
    return $values;
}

/** Keep the chosen radio value bold and black without carrying template highlight colors. */
function dxf_style_radio_value(DOMXPath $xpath, DOMNode $paragraph, string $token): void
{
    $namespace = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    foreach ($xpath->query('./w:r', $paragraph) ?: [] as $run) {
        $texts = $xpath->query('./w:t', $run);
        if ($texts === false || $texts->length !== 1 || $xpath->query('./*[not(self::w:rPr or self::w:t or self::w:tab)]', $run)?->length) continue;
        $text = $texts->item(0);
        if (!$text instanceof DOMElement || !str_contains($text->textContent, $token)) continue;
        $original = $text->textContent;
        $offset = strpos($original, $token);
        $before = substr($original, 0, $offset);
        $after = substr($original, $offset + strlen($token));
        $choiceRun = $run->cloneNode(true);
        foreach (iterator_to_array($xpath->query('./w:tab', $choiceRun) ?: []) as $tab) $choiceRun->removeChild($tab);
        $choiceText = $xpath->query('./w:t', $choiceRun)?->item(0);
        if (!$choiceText instanceof DOMElement) return;
        dxf_set_word_text($choiceText, $token);
        $properties = $xpath->query('./w:rPr', $choiceRun)?->item(0);
        if (!$properties instanceof DOMElement) {
            $properties = $paragraph->ownerDocument->createElementNS($namespace, 'w:rPr');
            $choiceRun->insertBefore($properties, $choiceRun->firstChild);
        }
        foreach (iterator_to_array($properties->childNodes) as $property) {
            if ($property instanceof DOMElement && in_array($property->localName, ['color', 'shd', 'highlight'], true)) {
                $properties->removeChild($property);
            }
        }
        if (!$xpath->query('./w:b', $properties)?->length) $properties->appendChild($paragraph->ownerDocument->createElementNS($namespace, 'w:b'));
        if ($before !== '' || $xpath->query('./w:tab', $run)?->length) {
            dxf_set_word_text($text, $before);
            $run->parentNode->insertBefore($choiceRun, $run->nextSibling);
        } else {
            $run->parentNode->replaceChild($choiceRun, $run);
        }
        if ($after !== '') {
            $suffixRun = $run->cloneNode(true);
            foreach (iterator_to_array($xpath->query('./w:tab', $suffixRun) ?: []) as $tab) $suffixRun->removeChild($tab);
            $suffixText = $xpath->query('./w:t', $suffixRun)?->item(0);
            if ($suffixText instanceof DOMElement) {
                dxf_set_word_text($suffixText, $after);
                $choiceRun->parentNode->insertBefore($suffixRun, $choiceRun->nextSibling);
            }
        }
        return;
    }
}

/** Mark a printed radio-choice list only when every declared option has a matching paragraph. */
function dxf_mark_radio_options(DOMXPath $xpath, array $descriptor, array $fieldValues): void
{
    $paragraphs = $xpath->query('//w:p');
    if ($paragraphs === false) return;
    $all = iterator_to_array($paragraphs);
    $namespace = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    $normalize = static function (string $text): string {
        $text = preg_replace('/\s+/u', ' ', trim($text)) ?? trim($text);
        return preg_replace('~\s*/\s*~u', '/', $text) ?? $text;
    };
    foreach ($descriptor['fields'] as $field) {
        if ($field['type'] !== 'radio' || ($fieldValues[$field['key']] ?? '') === '') continue;
        $anchor = null;
        foreach ($all as $index => $paragraph) {
            if (str_contains($paragraph->textContent, $field['token'])) { $anchor = $index; break; }
        }
        if ($anchor === null) continue;
        dxf_style_radio_value($xpath, $all[$anchor], $field['token']);
        $matches = [];
        foreach ($field['options'] as $option) {
            $label = $normalize($option['label']);
            for ($index = $anchor + 1; $index < min(count($all), $anchor + 25); $index++) {
                $candidate = $normalize($all[$index]->textContent);
                if ($candidate === $label || str_starts_with($candidate, $label . ' ')) {
                    if (in_array($index, $matches, true)) { $matches = []; break; }
                    $matches[$option['value']] = $index;
                    break;
                }
            }
        }
        if (count($matches) !== count($field['options'])) continue;
        foreach ($matches as $value => $index) {
            $paragraph = $all[$index];
            if ($value === $fieldValues[$field['key']]) {
                $runs = iterator_to_array($xpath->query('./w:r', $paragraph) ?: []);
                if ($runs === [] || $xpath->query('./*[not(self::w:pPr or self::w:r or self::w:proofErr)]', $paragraph)?->length) continue;
                foreach ($runs as $run) {
                    if ($xpath->query('./*[not(self::w:rPr or self::w:t)]', $run)?->length) continue 2;
                }
                $text = '';
                foreach ($runs as $run) foreach ($xpath->query('./w:t', $run) ?: [] as $node) $text .= $node->textContent;
                $run = $paragraph->ownerDocument->createElementNS($namespace, 'w:r');
                $firstProperties = $xpath->query('./w:rPr', $runs[0])?->item(0);
                $properties = $firstProperties instanceof DOMElement
                    ? $firstProperties->cloneNode(true)
                    : $paragraph->ownerDocument->createElementNS($namespace, 'w:rPr');
                $border = $paragraph->ownerDocument->createElementNS($namespace, 'w:bdr');
                $border->setAttributeNS($namespace, 'w:val', 'single');
                $border->setAttributeNS($namespace, 'w:sz', '12');
                $border->setAttributeNS($namespace, 'w:space', '5');
                $border->setAttributeNS($namespace, 'w:color', '2B6CB0');
                $properties->appendChild($border);
                $run->appendChild($properties);
                $wordText = $paragraph->ownerDocument->createElementNS($namespace, 'w:t');
                dxf_set_word_text($wordText, $text);
                $run->appendChild($wordText);
                foreach (iterator_to_array($paragraph->childNodes) as $child) {
                    if ($child instanceof DOMElement && $child->localName !== 'pPr') $paragraph->removeChild($child);
                }
                $paragraph->appendChild($run);
            } else {
                foreach ($xpath->query('.//w:r', $paragraph) ?: [] as $run) {
                    $properties = $xpath->query('./w:rPr', $run)?->item(0);
                    if (!$properties instanceof DOMElement) {
                        $properties = $paragraph->ownerDocument->createElementNS($namespace, 'w:rPr');
                        $run->insertBefore($properties, $run->firstChild);
                    }
                    if ($xpath->query('./w:strike', $properties)?->length) continue;
                    $properties->appendChild($paragraph->ownerDocument->createElementNS($namespace, 'w:strike'));
                }
            }
        }
    }
}

function dxf_generate_docx(string $source, array $descriptor, array $fieldValues, string $destination): array
{
    $descriptor = dxf_descriptor_validate($descriptor);
    dxf_validate_docx($source, $descriptor);
    $tokens = [];
    foreach ($descriptor['fields'] as $field) $tokens[$field['token']] = dxf_display_field_value($field, (string)($fieldValues[$field['key']] ?? ''));
    if (file_exists($destination) || is_link($destination)) throw new RuntimeException('DOCX output destination already exists.');
    $input = fopen($source, 'rb'); $output = fopen($destination, 'xb');
    if ($input === false || $output === false) throw new RuntimeException('DOCX output stage could not be created.');
    try {
        if (stream_copy_to_stream($input, $output) === false) throw new RuntimeException('DOCX output copy failed.');
    } finally { fclose($input); fclose($output); }
    chmod($destination, 0660);
    $zip = new ZipArchive();
    if ($zip->open($destination) !== true) { @unlink($destination); throw new RuntimeException('DOCX output package could not be opened.'); }
    try {
        $replaced = 0;
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = $zip->getNameIndex($index);
            if (!is_string($name) || preg_match('~\Aword/(?:document|header[0-9]+|footer[0-9]+|footnotes|endnotes|comments)\.xml\z~', $name) !== 1) continue;
            $xml = $zip->getFromIndex($index);
            if (!is_string($xml)) throw new RuntimeException('DOCX output XML could not be read.');
            $document = dxf_xml_document($xml, $name);
            $xpath = new DOMXPath($document);
            $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
            dxf_mark_radio_options($xpath, $descriptor, $fieldValues);
            foreach ($xpath->query('//w:p') ?: [] as $paragraph) {
                $paragraphValues = dxf_fill_ruled_table_lines($xpath, $paragraph, $tokens);
                $replaced += dxf_replace_paragraph_tokens($xpath, $paragraph, $paragraphValues);
            }
            $serialized = $document->saveXML();
            if (!is_string($serialized) || !$zip->addFromString($name, $serialized)) throw new RuntimeException('DOCX output XML could not be saved.');
        }
        if ($replaced < count($tokens)) throw new RuntimeException('DOCX generation did not replace every required token.');
    } catch (Throwable $error) {
        $zip->close(); @unlink($destination); throw $error;
    }
    if (!$zip->close()) { @unlink($destination); throw new RuntimeException('DOCX output package could not be finalized.'); }
    dxf_validate_docx($destination, null);
    return ['sha256' => hash_file('sha256', $destination), 'size' => filesize($destination) ?: 0, 'replacements' => $replaced];
}
