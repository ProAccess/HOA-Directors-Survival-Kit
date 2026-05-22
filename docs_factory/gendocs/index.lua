-- index.lua: Document index support for docx and PDF output
--
-- Entry markup in markdown:
--   [visible text]{.index}                    indexes the visible text as-is
--   [visible text]{.index key="Entry, Sub"}   indexes under the specified key
--
-- Sub-entries use a comma separator in the key:
--   [term]{.index key="Finances, reserves"}
--
-- YAML configuration (in template YAML):
--   index:
--     enabled: false        # true to append index at end of document
--     columns: 2            # number of columns in the rendered index
--     headings: true        # include A, B, C... letter section headings
--     heading_style: ''     # Word paragraph style for letter headings (blank = Word default)
--
-- Shorthand (enabled only, all other settings default):
--   index: true
--
-- PDF/LaTeX note: also add to header-includes in YAML:
--   header-includes:
--     - \usepackage{makeidx}
--     - \makeindex
local utils =
    require 'pandoc.utils'

-- Configuration with defaults
local cfg = {enabled=false,
    columns=2, headings=true,
    heading_style=''}

-- ── Meta: read configuration from YAML ───────────────────────────────────────

function Meta(meta)
    local idx = meta.index
    if idx == nil then
        return
    end

    -- Shorthand: index: true / index: false
    if type(idx) == 'boolean' then
        cfg.enabled = idx
        return
    end

    if idx.enabled ~= nil then
        cfg.enabled =
            (idx.enabled == true)
    end
    if idx.columns ~= nil then
        local n =
            tonumber(
                utils.stringify(
                    idx.columns))
        if n then
            cfg.columns =
                math.floor(n)
        end
    end
    if idx.headings ~= nil then
        cfg.headings =
            (idx.headings == true)
    end
    if idx.heading_style ~= nil then
        cfg.heading_style =
            utils.stringify(
                idx.heading_style)
    end
end

-- ── Helpers ───────────────────────────────────────────────────────────────────

-- Build OpenXML for a hidden XE (Index Entry) field
local function xe_openxml(key)
    key = key:gsub('"', '\\"') -- escape embedded double-quotes
    return
        '<w:r><w:rPr><w:vanish/></w:rPr><w:fldChar w:fldCharType="begin"/></w:r>' ..
            '<w:r><w:rPr><w:vanish/></w:rPr>' ..
            '<w:instrText xml:space="preserve"> XE "' ..
            key ..
            '" </w:instrText></w:r>' ..
            '<w:r><w:rPr><w:vanish/></w:rPr><w:fldChar w:fldCharType="end"/></w:r>'
end

-- Escape special makeindex characters for LaTeX
local function latex_index_key(key)
    -- makeindex uses ! for sub-entries, @ for sort key, | for special cmds, " as escape
    -- We convert comma-separated "Entry, Sub" to makeindex "Entry!Sub"
    key = key:gsub(',%s*', '!')
    key = key:gsub('[|@"]',
        function(c)
            return '"' .. c
        end)
    return key
end

-- ── Span: convert {.index} spans to format-specific markup ───────────────────

function Span(span)
    if not span.classes:includes(
        'index') then
        return nil
    end

    local display = span.content
    local key =
        span.attributes['key'] or
            utils.stringify(span)

    if FORMAT == 'docx' then
        -- Visible text followed by a hidden XE field
        return pandoc.List(
            {pandoc.Span(display),
                pandoc.RawInline(
                    'openxml',
                    xe_openxml(key))})

    elseif FORMAT == 'latex' then
        return pandoc.List(
            {pandoc.Span(display),
                pandoc.RawInline(
                    'latex',
                    string.format(
                        '\\index{%s}',
                        latex_index_key(
                            key)))})

    else
        -- HTML and others: render the visible text only
        return display
    end
end

-- ── Pandoc: append the index block when enabled ───────────────────────────────

function Pandoc(doc)
    if not cfg.enabled then
        return doc
    end

    local blocks =
        doc.blocks:clone()

    if FORMAT == 'docx' then

        -- Build INDEX field instruction
        local instr = 'INDEX'
        instr = instr ..
                    string.format(
                ' \\c "%d"',
                cfg.columns)
        if cfg.headings then
            instr =
                instr .. ' \\h "A"'
        end
        if cfg.heading_style ~= '' then
            -- \e sets the heading style
            instr =
                instr ..
                    string.format(
                        ' \\e "%s"',
                        cfg.heading_style)
        end

        local openxml = -- Page break before the index
       
            '<w:p><w:r><w:br w:type="page"/></w:r></w:p>' ..
                -- "Index" heading (uses the document's Heading 1 style)
                '<w:p><w:pPr><w:pStyle w:val="Heading1"/></w:pPr>' ..
                '<w:r><w:t>Index</w:t></w:r></w:p>' ..
                -- INDEX field with a placeholder result that prompts the user to update
                '<w:p>' ..
                '<w:r><w:fldChar w:fldCharType="begin"/></w:r>' ..
                '<w:r><w:instrText xml:space="preserve"> ' ..
                instr ..
                ' </w:instrText></w:r>' ..
                '<w:r><w:fldChar w:fldCharType="separate"/></w:r>' ..
                '<w:r><w:t>[ Right-click this field and select Update Field to generate the index ]</w:t></w:r>' ..
                '<w:r><w:fldChar w:fldCharType="end"/></w:r>' ..
                '</w:p>'

        table.insert(blocks,
            pandoc.RawBlock(
                'openxml', openxml))

    elseif FORMAT == 'latex' then
        -- Requires \usepackage{makeidx} and \makeindex in header-includes (see YAML note above)
        table.insert(blocks,
            pandoc.RawBlock(
                'latex',
                '\\clearpage\n\\printindex'))
    end

    return pandoc.Pandoc(blocks,
        doc.meta)
end

-- Filter table — order matters: Meta first, then Span, then whole-document pass
return {{Meta=Meta}, {Span=Span},
    {Pandoc=Pandoc}}
