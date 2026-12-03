<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/validation.php';
require dirname(__DIR__) . '/includes/descriptor.php';
require dirname(__DIR__) . '/includes/docx.php';
$failures=0;$check=static function(bool $ok,string $message)use(&$failures):void{echo($ok?'ok':'not ok').' - '.$message.PHP_EOL;if(!$ok)$failures++;};$throws=static function(callable $fn):bool{try{$fn();return false;}catch(DomainException|RuntimeException){return true;}};
$directory=sys_get_temp_dir().'/dxf-test-'.bin2hex(random_bytes(6));mkdir($directory,0700,true);
$make=static function(string $path,string $document,array $extra=[]):void{$zip=new ZipArchive();if($zip->open($path,ZipArchive::CREATE|ZipArchive::EXCL)!==true)throw new RuntimeException('fixture');$zip->addFromString('[Content_Types].xml','<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');$zip->addFromString('_rels/.rels','<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="r1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');$zip->addFromString('word/document.xml',$document);foreach($extra as $name=>$value)$zip->addFromString($name,$value);$zip->close();};
$word='<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>{{person.</w:t></w:r><w:r><w:t>full_name}}</w:t></w:r></w:p></w:body></w:document>';
$source=$directory.'/source.docx';$make($source,$word);$descriptor=dxf_descriptor_validate(['schema'=>'docx-form/v1','document_filename'=>'result.docx','fields'=>[['key'=>'person.full_name','label'=>'Full name','type'=>'text','required'=>true,'max_length'=>160,'token'=>'{{person.full_name}}']], 'print'=>[]]);
$metadata=dxf_validate_docx($source,$descriptor);$check($metadata['entries']===3,'valid minimal DOCX and split placeholder pass');
$output=$directory.'/output.docx';dxf_generate_docx($source,$descriptor,['person.full_name'=>'A < B & "quoted"'],$output);$zip=new ZipArchive();$zip->open($output);$xml=(string)$zip->getFromName('word/document.xml');$zip->close();$dom=dxf_xml_document($xml,'word/document.xml');$check(str_contains($dom->textContent,'A < B & "quoted"')&&!str_contains($xml,'< B'),'user values are serialized as XML text, not markup');
$multilineWord = '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>Before {{reason}} after {{note}}</w:t></w:r></w:p><w:p><w:r><w:t>{{rea</w:t></w:r><w:r><w:t>son}}</w:t></w:r></w:p></w:body></w:document>';
$multilineSource = $directory . '/multiline-source.docx'; $make($multilineSource, $multilineWord);
$multilineDescriptor = dxf_descriptor_validate(['schema'=>'docx-form/v1','document_filename'=>'multiline.docx','fields'=>[
    ['key'=>'reason','label'=>'Reason','type'=>'textarea','required'=>true,'token'=>'{{reason}}'],
    ['key'=>'note','label'=>'Note','type'=>'text','required'=>true,'token'=>'{{note}}'],
]]);
$multilineOutput = $directory . '/multiline-output.docx';
dxf_generate_docx($multilineSource, $multilineDescriptor, ['reason'=>"First line\r\n\r\nThird line", 'note'=>'done'], $multilineOutput);
$zip = new ZipArchive(); $zip->open($multilineOutput); $multilineXml = (string)$zip->getFromName('word/document.xml'); $zip->close();
$multilineDom = dxf_xml_document($multilineXml, 'word/document.xml');
$multilineXpath = new DOMXPath($multilineDom); $multilineXpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
$check($multilineXpath->query('//w:p[1]//w:br')->length === 2 && $multilineXpath->query('//w:p[2]//w:br')->length === 2, 'multiline textarea becomes real Word breaks for same-run and split placeholders');
$check($multilineXpath->query('//w:p[1]//w:t[last()]')->item(0)->textContent === 'Third line after done'
    && $multilineXpath->query('//w:p[1]//w:t[2]')->item(0)->textContent === ''
    && !str_contains($multilineXml, "First line\n"), 'blank lines and adjacent placeholder text survive generation');
$ruledWord = '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:tbl><w:tr><w:tc><w:p><w:r><w:t>{{reason}}</w:t></w:r></w:p></w:tc></w:tr><w:tr><w:tc><w:p/></w:tc></w:tr><w:tr><w:tc><w:p/></w:tc></w:tr></w:tbl></w:body></w:document>';
$ruledSource = $directory . '/ruled-source.docx'; $make($ruledSource, $ruledWord);
$ruledDescriptor = dxf_descriptor_validate(['schema'=>'docx-form/v1','document_filename'=>'ruled.docx','fields'=>[
    ['key'=>'reason','label'=>'Reason','type'=>'textarea','required'=>true,'token'=>'{{reason}}'],
]]);
$ruledOutput = $directory . '/ruled-output.docx';
dxf_generate_docx($ruledSource, $ruledDescriptor, ['reason'=>"First line\n\nThird line"], $ruledOutput);
$zip = new ZipArchive(); $zip->open($ruledOutput); $ruledXml = (string)$zip->getFromName('word/document.xml'); $zip->close();
$ruledDom = dxf_xml_document($ruledXml, 'word/document.xml');
$ruledXpath = new DOMXPath($ruledDom); $ruledXpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
$check($ruledXpath->query('//w:tbl/w:tr[1]/w:tc/w:p')->item(0)->textContent === 'First line'
    && $ruledXpath->query('//w:tbl/w:tr[2]/w:tc/w:p')->item(0)->textContent === ''
    && $ruledXpath->query('//w:tbl/w:tr[3]/w:tc/w:p')->item(0)->textContent === 'Third line'
    && $ruledXpath->query('//w:tbl//w:br')->length === 0, 'entered lines fill existing ruled table rows in preview and downloaded DOCX');
$wrappedWord = str_replace('<w:tr><w:tc><w:p><w:r><w:t>{{reason}}</w:t>',
    '<w:tblGrid><w:gridCol w:w="8590"/></w:tblGrid><w:tr><w:tc><w:p><w:pPr><w:rPr><w:sz w:val="19"/></w:rPr></w:pPr><w:r><w:t>{{reason}}</w:t>', $ruledWord);
$wrappedSource = $directory . '/wrapped-source.docx'; $make($wrappedSource, $wrappedWord);
$wrappedOutput = $directory . '/wrapped-output.docx';
$longReason = str_repeat('alasan panjang ', 9);
dxf_generate_docx($wrappedSource, $ruledDescriptor, ['reason'=>$longReason], $wrappedOutput);
$zip = new ZipArchive(); $zip->open($wrappedOutput); $wrappedXml = (string)$zip->getFromName('word/document.xml'); $zip->close();
$wrappedDom = dxf_xml_document($wrappedXml, 'word/document.xml');
$wrappedXpath = new DOMXPath($wrappedDom); $wrappedXpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
$wrappedRows = $wrappedXpath->query('//w:tbl/w:tr');
$check(trim($wrappedRows->item(1)->textContent) !== ''
    && mb_strwidth($wrappedRows->item(0)->textContent, 'UTF-8') <= 77
    && str_replace(' ', '', $wrappedRows->item(0)->textContent . $wrappedRows->item(1)->textContent . $wrappedRows->item(2)->textContent) === str_replace(' ', '', $longReason),
    'long text wraps onto following ruled rows without a manual Enter or lost words');
$radioWord = '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
    . '<w:p><w:r><w:rPr><w:color w:val="FFFFFF"/><w:shd w:fill="C62828"/></w:rPr><w:t>{{purpose}}</w:t></w:r></w:p>'
    . '<w:p><w:r><w:t>Riset Kepustakaan</w:t></w:r></w:p><w:p><w:r><w:t>Wawancara</w:t></w:r></w:p>'
    . '<w:p><w:r><w:tab/><w:t>: {{context}}</w:t></w:r></w:p>'
    . '<w:p><w:r><w:t>Menyusun makalah untuk tugas mata kuliah </w:t></w:r><w:r><w:t>{{course}}</w:t></w:r></w:p>'
    . '<w:p><w:r><w:t>Menyusun skripsi sarjana S1/ Tugas Akhir</w:t></w:r></w:p></w:body></w:document>';
$radioSource = $directory . '/radio-source.docx'; $make($radioSource, $radioWord);
$radioDescriptor = dxf_descriptor_validate(['schema'=>'docx-form/v1','document_filename'=>'radio.docx','fields'=>[
    ['key'=>'purpose','label'=>'Purpose','type'=>'radio','required'=>true,'options'=>[['value'=>'Riset Kepustakaan','label'=>'Riset Kepustakaan'],['value'=>'Wawancara','label'=>'Wawancara']]],
    ['key'=>'context','label'=>'Context','type'=>'radio','required'=>true,'options'=>[['value'=>'Makalah','label'=>'Menyusun makalah untuk tugas mata kuliah'],['value'=>'Skripsi','label'=>'Menyusun skripsi sarjana S1 / Tugas Akhir']]],
    ['key'=>'course','label'=>'Course','type'=>'text'],
]]);
$radioOutput = $directory . '/radio-output.docx';
dxf_generate_docx($radioSource, $radioDescriptor, ['purpose'=>'Wawancara','context'=>'Skripsi','course'=>''], $radioOutput);
$zip = new ZipArchive(); $zip->open($radioOutput); $radioXml = (string)$zip->getFromName('word/document.xml'); $zip->close();
$radioDom = dxf_xml_document($radioXml, 'word/document.xml');
$radioXpath = new DOMXPath($radioDom); $radioXpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
$check($radioXpath->query('//w:p[w:r/w:t="Wawancara"]/w:r/w:rPr/w:bdr')->length === 1
    && $radioXpath->query('//w:p[w:r/w:t="Menyusun skripsi sarjana S1/ Tugas Akhir"]/w:r/w:rPr/w:bdr')->length === 1
    && $radioXpath->query('//w:p[w:r/w:t="Riset Kepustakaan"]//w:strike')->length === 1
    && $radioXpath->query('//w:p[w:r/w:t="Menyusun makalah untuk tugas mata kuliah "]//w:strike')->length === 2,
    'selected radio options receive a blue border while unselected options are struck in the DOCX');
$check($radioXpath->query('//w:p[w:r/w:t="Wawancara"]/w:r/w:rPr/w:bdr/@w:sz')->item(0)?->nodeValue === '12'
    && $radioXpath->query('//w:p[w:r/w:t="Wawancara"]/w:r/w:rPr/w:bdr/@w:space')->item(0)?->nodeValue === '5'
    && $radioXpath->query('//w:p[w:r/w:t="Wawancara"]/w:r/w:rPr/w:bdr/@w:color')->item(0)?->nodeValue === '2B6CB0'
    && $radioXpath->query('//w:p[w:r/w:t="Wawancara"]/w:r/w:rPr/w:bdr')->length === 1,
    'selected option uses the stronger, spaced blue outline');
$check($radioXpath->query('//w:body/w:p[1]/w:r/w:rPr/w:b')->length === 1
    && $radioXpath->query('//w:body/w:p[1]/w:r/w:rPr/w:shd | //w:body/w:p[1]/w:r/w:rPr/w:color')->length === 0
    && $radioXpath->query('//w:body/w:p[4]/w:r[w:t="Skripsi"]/w:rPr/w:b')->length === 1
    && $radioXpath->query('//w:body/w:p[4]/w:r[w:t=": "]/w:rPr/w:b')->length === 0,
    'radio values are black and bold without red shading, while punctuation stays plain');
$traversal=$directory.'/traversal.docx';$make($traversal,$word,['../escape.xml'=>'<x/>']);$check($throws(static fn()=>dxf_validate_docx($traversal,$descriptor)),'ZIP traversal is rejected');
$dateDescriptor = dxf_descriptor_validate(['schema'=>'docx-form/v1','document_filename'=>'dated.docx','fields'=>[
    ['key'=>'signed_on','label'=>'Date','type'=>'date','required'=>true],
    ['key'=>'optional_date','label'=>'Optional date','type'=>'date'],
    ['key'=>'reference','label'=>'Reference','type'=>'text'],
]]);
$dateSource = $directory . '/dated-source.docx';
$make($dateSource, str_replace('{{person.</w:t></w:r><w:r><w:t>full_name}}', '{{signed_</w:t></w:r><w:r><w:t>on}} {{optional_date}} {{reference}}', $word));
foreach (['2026-01-31'=>'31-01-2026', '2024-02-29'=>'29-02-2024'] as $iso => $display) {
    $values = dxf_validate_values($dateDescriptor, ['signed_on'=>$iso,'optional_date'=>'','reference'=>$iso], 'self_declared')['values'];
    $before = dxf_values_json($dateDescriptor, $values);
    $dateOutput = $directory . '/date-' . $iso . '.docx';
    dxf_generate_docx($dateSource, $dateDescriptor, $values, $dateOutput);
    $zip = new ZipArchive(); $zip->open($dateOutput);
    $dateXml = (string)$zip->getFromName('word/document.xml'); $zip->close();
    $check(dxf_xml_document($dateXml, 'word/document.xml')->textContent === $display . '  ' . $iso, 'DOCX formats only date fields, preserves empty dates and date-like text: ' . $iso);
    $check(dxf_values_json($dateDescriptor, $values) === $before && $values['signed_on'] === $iso, 'generation preserves canonical input and integrity hash: ' . $iso);
}
$check($throws(static fn()=>dxf_display_field_value(['type'=>'date'], '2026-02-29')), 'invalid calendar date is not silently rolled forward');
$collision=$directory.'/collision.docx';$make($collision,$word,['WORD/document.xml'=>$word]);$check($throws(static fn()=>dxf_validate_docx($collision,$descriptor)),'case-colliding ZIP entries are rejected');
$external=$directory.'/external.docx';$make($external,$word,['word/_rels/document.xml.rels'=>'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="x" TargetMode="External" Target="https://example.test/x"/></Relationships>']);$check($throws(static fn()=>dxf_validate_docx($external,$descriptor)),'external relationships are rejected');
$attachedRelationship=$directory.'/attached-relationship.docx';$make($attachedRelationship,$word,['word/_rels/settings.xml.rels'=>'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="x" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/attachedTemplate" Target="template.dotx"/></Relationships>']);$check($throws(static fn()=>dxf_validate_docx($attachedRelationship,$descriptor)),'attached-template relationship types are rejected');
$macro=$directory.'/macro.docx';$make($macro,$word,['word/vbaProject.bin'=>'binary']);$check($throws(static fn()=>dxf_validate_docx($macro,$descriptor)),'macro payloads are rejected');
$encrypted=$directory.'/encrypted.docx';$make($encrypted,$word);$encryptedZip=new ZipArchive();$encryptedZip->open($encrypted);$encryptedZip->setPassword('fixture-password');$encryptedSet=$encryptedZip->setEncryptionName('word/document.xml',ZipArchive::EM_AES_256,'fixture-password');$encryptedZip->close();$check($encryptedSet&&$throws(static fn()=>dxf_validate_docx($encrypted,$descriptor)),'encrypted entries are rejected');
$bomb=$directory.'/ratio.docx';$make($bomb,$word,['word/media/blob.bin'=>str_repeat("\0",1048576)]);$check($throws(static fn()=>dxf_validate_docx($bomb,$descriptor)),'unsafe compression ratios are rejected');
$malformed=$directory.'/malformed.docx';$make($malformed,'<w:document>');$check($throws(static fn()=>dxf_validate_docx($malformed,$descriptor)),'malformed XML is rejected');
$doctype=$directory.'/doctype.docx';$make($doctype,'<?xml version="1.0"?><!DOCTYPE x [<!ENTITY e "x">]><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>&e;{{person.full_name}}</w:t></w:r></w:p></w:body></w:document>');$check($throws(static fn()=>dxf_validate_docx($doctype,$descriptor)),'DOCTYPE and entity declarations are rejected');
$utf16=$directory.'/utf16.docx';$make($utf16,"\xFF\xFE".mb_convert_encoding('<?xml version="1.0" encoding="UTF-16"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"/>','UTF-16LE','UTF-8'));$check($throws(static fn()=>dxf_validate_docx($utf16,$descriptor)),'non-UTF-8 XML is rejected');
$active=['fldSimple'=>'<w:fldSimple w:instr="INCLUDETEXT https://example.test/x"/>','fldChar'=>'<w:fldChar w:fldCharType="begin"/>','instrText'=>'<w:instrText>DDEAUTO calc</w:instrText>','dataBinding'=>'<w:dataBinding w:xpath="/x"/>','attachedTemplate'=>'<w:attachedTemplate/>','customXml'=>'<w:customXml><w:r><w:t>x</w:t></w:r></w:customXml>'];
foreach($active as $name=>$markup){$path=$directory.'/active-'.$name.'.docx';$make($path,'<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'.$markup.'<w:p><w:r><w:t>{{person.full_name}}</w:t></w:r></w:p></w:body></w:document>');$check($throws(static fn()=>dxf_validate_docx($path,$descriptor)),'Word '.$name.' constructs are rejected');}
foreach(scandir($directory)?:[] as $entry)if($entry!=='.'&&$entry!=='..')unlink($directory.'/'.$entry);rmdir($directory);exit($failures===0?0:1);
