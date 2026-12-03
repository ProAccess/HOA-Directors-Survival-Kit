function Pandoc(doc)
  if FORMAT == 'docx' then
    table.insert(doc.blocks, 1, pandoc.RawBlock('openxml',
      '<w:p><w:pPr><w:pStyle w:val="HOAWordBodyBoundary"/></w:pPr></w:p>'))
  end
  return doc
end
