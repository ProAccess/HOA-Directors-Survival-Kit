--[[  --  Copyright 2022 George Markle - 22/11/20
]] -- Global variables that must be available for both Meta and heading processing
local stringify = (require "pandoc.utils").stringify
local err_msg = "" -- Init
local hdg_text -- Current heading text
local dims = {"%", "in", "inches", "px", "pixels", "cm", "mm"}

local level = 0 -- Init heading level
local prev_level = 0 -- Previous heading level -- Init level to be incremented
local valid_hdg_attr_names =
    { -- Names of valid parameters. Each parameter and its value separated by "="
        "keep_with_next", -- For latex/pdf: If header orphaned, move to next page if within x lines of bottom.
        "numbering", -- Heading numbering: on/true, off/false. Turns numbering on or off.
        "number_reset_to", -- Reset heading number to indicated value. Sub-nums reset to 1.
        "hdg_label", -- Custom heading preface, e.g., "Section", "Appendix", etc.
        "hdg_label_size", -- Label font size
        "hdg_label_style", -- Label style
        "hdg_sep", -- Heading separator between number and heading
        "hdg_targ" -- Heading link target
    }
local hdg_params = {} -- Contains heading parameters {["param"],{default, global, this}}
local default_i = 1 -- 'Default' column of heading params table
local global_i = 2 -- 'Global' column of heading params table
local this_i = 3 -- 'This heading-specific' column of heading params table

-- Section label type allows defining numbered sections with custom labels
local hdg_labels = {}
local hdg_label = ""
local hdg_lbl = ""
local hdg_nums = {} -- Holds current number associated with heading level
hdg_nums[1] = 0 -- Init first section#
local hdg_number = ""
local hdg_nm = ""
local numbering -- true/false, indicates if numbering active
local prev_numbering = false -- Allows latex heading numbering to be set only if status change
local hdg_sep = ""
local label_sep1 -- 1st label separater part will have same style as label
local label_sep2 -- 2nd label separater part will have same style as heading
local hdg_targ -- Heading link target

-- Heading text lists
local section_numbers = {-1, 0, 1, 2, 3, 4, 5} -- Follow Latex conventions
local section_names = {
    "part", "chapter", "section", "subsection", "subsubsection", "paragraph",
    "subparagraph"
}

local label_sizes = {
    "tiny", "smaller", "small", "normal", "large", "larger", "huge"
}
local hdg_ltx_label_sizes = { -- heading text sizes
    ["tiny"] = '\\small{X}',
    ["smaller"] = '\\small{X}',
    ["small"] = '\\small{X}',
    ["normal"] = "\\normalsize{X}",
    ["large"] = '\\large{X}',
    ["larger"] = '\\large{X}',
    ["huge"] = '\\large{X}'
}
local hdg_html_label_sizes = { -- heading text sizes
    ["tiny"] = '.3em',
    ["smaller"] = '.5em',
    ["small"] = '.8em',
    ["normal"] = '1.0em',
    ["large"] = '1.2em',
    ["larger"] = '1.5em',
    ["huge"] = '2em'
}
local hdg_docx_label_sizes = { -- heading text sizes
    ["tiny"] = '<w:sz w:val="12" />',
    ["smaller"] = '<w:sz w:val="16" />',
    ["small"] = '<w:sz w:val="20" />',
    ["normal"] = '<w:sz w:val="24" />',
    ["large"] = '<w:sz w:val="28" />',
    ["larger"] = '<w:sz w:val="32" />',
    ["huge"] = '<w:sz w:val="36" />'
}
local text_styles_list = {
    "plain", "normal", "italic", "bold", "oblique", "bold-oblique",
    "bold-italic"
}
local affirm_list = {"true", "yes", "false", "no"}
local docx_hdg_par_style = "" -- Initialize paragraph frame style
local docx_hdg_label_styles = { -- Text style Open Office codes
    ["plain"] = '<w:b w:val="false"/><w:i w:val="false"/>',
    ["normal"] = '<w:b w:val="false"/><w:i w:val="false"/>',
    ["italic"] = '<w:i w:val="true"/>',
    ["bold"] = '<w:b w:val="true"/>',
    ["oblique"] = '<w:i w:val="true"/>',
    ["bold-oblique"] = '<w:b w:val="true"/><w:i w:val="true"/>',
    ["bold-italic"] = '<w:b w:val="true"/><w:i w:val="true"/>'
}
local ltx_hdg_label_styles = { -- Text style latex/PDF codes
    ["plain"] = "{X}",
    ["normal"] = "{X}",
    ["italic"] = '\\textit{X}',
    ["oblique"] = '\\textit{X}',
    ["bold"] = '\\textbf{X}',
    ["bold-oblique"] = '\\textit{\\textbf{X}}',
    ["bold-italic"] = '\\textit{\\textbf{X}}'
}
local ltx_hdg_label_alignment = { -- heading text alignment
    ["left"] = '\\raggedright',
    ["center"] = '\\centering',
    ["right"] = '\\raggedleft'
}

-- local doc_specific_i = 4 -- 'Document-type-specific' column of heading params table
local doctypes = {"html", "epub", "docx", "pdf", "latex", "gfm", "markdown"}
local doctype_overrides = {} -- Will contain any document-type-specific overrides
local doctype = string.match(FORMAT, "[%a]+")
print("Format: " .. doctype)

local ptr -- General purpose counter/pointer
local hdg_hits = 0 -- Counter allows detection of first hit to set heading numbering

-- META FUNCTION — Meta stores variables used in headings filter
function Meta(meta)
    local err = ""
    local i
    local j
    local key
    local value
    local done = false
    local ptr = 1

    -- Specify param value defaults
    hdg_params = {
        ["keep_with_next"] = {"4", nil, nil},
        ["numbering"] = {nil, nil, nil},
        ["number_reset_to"] = {1, nil, nil},
        ["hdg_label"] = {"", nil, nil},
        ["hdg_label_size"] = {"normal", nil, nil},
        ["hdg_label_style"] = {"normal", nil, nil},
        ["hdg_sep"] = {"___", nil, nil},
        ["hdg_targ"] = {nil, nil, nil}
    }

    reset_nums_below(1) -- Reset all numbers above section level
    reset_hdg_params() -- Init variables at this level before next headings
    doctype_overrides = {} -- Clear record of doc-type-specific overrides
    ptr = 1 -- Init pointer
    if meta.sectionator ~= nil then
        local glParStr = stringify(meta.sectionator)
        glParStr = string.gsub(glParStr, "“", '"') -- Clean of any Pandoc open quotes that disables standard expressions
        glParStr = string.gsub(glParStr, "”", '"') -- Clean of any Pandoc open quotes that disable standard expressions
        -- print("Processing globals: " .. glParStr)
        repeat -- Gather any meta-specified global sectionator parameters
            i, j = string.find(glParStr, "[%a%:%_]+%s*=", ptr) -- Look for param name
            if i == nil then
                done = true
                break
            end
            key = trim(string.sub(glParStr, i, j - 1))
            ptr = j
            value = string.match(string.sub(glParStr, j + 1, j + 50),
                                 "[%%%-%+%_%w%.%:%s]+")
            -- print("key: " .. key .. "; value: " .. value)
            if value == nil then
                done = true
                break
            end
            ptr = j + 1
            err = recordParam(key, value, global_i, doctype_overrides) -- Save information
            if #err > 0 then -- If error
                err_msg = err_msg .. err .. "\n"
            end
        until done
    else
        -- print("No 'sectionator' statement found in Meta section.")
    end
    -- for ptr = 1, #doctype_overrides, 1 do -- print all overrides
    --     print("Global override number " .. ptr .. " is: " ..
    --               doctype_overrides[ptr][1][2])
    -- end
    doctype_override(global_i, doctype_overrides) -- Override any parameters where doc-specific override indicated
    return meta
end

-- *************************************************************************
-- Reset these variables before next heading
function reset_hdg_params()
    for ptr = 1, #valid_hdg_attr_names, 1 do -- Reset all param vals for current heading
        -- print("ptr: " .. ptr .. "; valid_hdg_attr_names[ptr]: " ..
        --           valid_hdg_attr_names[ptr])
        hdg_params[valid_hdg_attr_names[ptr]][this_i] = nil
    end
end

-- *************************************************************************
-- Reset section numbers above this level
function reset_nums_below(n)
    print("Initing reset_below level " .. n .. " up to level " ..
              tostring(#section_names))
    for ptr = (n + 1), #section_names, 1 do
        hdg_nums[ptr] = 1
        -- print("hdg_nums[ptr] at level " .. ptr .. " is " .. hdg_nums[ptr])
    end
end

-- *************************************************************************
-- Intercept headers and add code to ensure will not be orphaned. 
function Header(hdg)

    local sec_type -- section, subsection, etc.
    local r = ""
    local name = ""
    local val = ""
    local err_msg = "" -- Reset error message
    local label_sep1 = "" -- 1st label separater part will have same style as label
    local label_sep2 = "" -- 2nd label separater part will have same style as heading

    local hdg_label_html_style = "" -- label html style accumulator
    local hdg_label_docx_style = "" -- label docx style accumulator
    local hdg_label_ltx_style = "X" -- label ltx style accumulator

    reset_hdg_params() -- Init params at this level before loading new params
    hdg_hits = hdg_hits + 1 -- Increment heading number
    if hdg.content ~= nil then
        hdg_text = stringify(hdg.content)
    else
        hdg_text = "" -- Empty string
    end
    print("ATTRIBUTES for " .. hdg_text .. ": " .. tostring(hdg.attr))
    level = hdg.level -- Level of this heading
    -- print("level: " .. level .. "; prev_level: " .. prev_level ..
    --           "; tostring(hdg_nums[level]): " .. tostring(hdg_nums[level]))
    if #hdg.attributes ~= 0 then
        -- Gather attributes and ensure each attribute name is valid
        doctype_overrides = {} -- Clear record of doc-type-specific overrides
        for ptr = 1, #hdg.attributes, 1 do -- Gather parameters from heading
            r = r .. "heading attribute item: " .. hdg.attributes[ptr][1] ..
                    " - " .. hdg.attributes[ptr][2] .. '\n'
            name = hdg.attributes[ptr][1]
            val = hdg.attributes[ptr][2]
            -- print("HEADER ATTR " .. ptr .. ": " .. name, val)
            err = recordParam(name, val, this_i, doctype_overrides) -- Record values from heading attributes
            if #err > 0 then err_msg = err_msg .. err end
        end
        if hdg_params["numbering"][global_i] == true then
            hdg_params["numbering"][this_i] = true -- 
            hdg_params["numbering"][global_i] = nil -- Numbering is turned on or off only at headings
        end
        doctype_override(this_i, doctype_overrides) -- Override any param for which doc-type constraint indicated
    end

    -- *************************************************************************
    val = getParam("hdg_label") -- Heading figure label, e.g. 'Section', allowing sequencial numbering of custom label
    if val ~= nil then
        hdg_label = val
        hdg_labels[level] = hdg_label
    end

    val, par_source = getParam("keep_with_next") -- Indicates margin should be restored after heading
    if tonumber(val) > 2 then
        keep_with_next = val
    else
        keep_with_next = hdg_params["keep_with_next"][default_i]
        err_msg = err_msg ..
                      "Parameter 'keep_with_next' must be greater than 2. (Heading '" ..
                      hdg_text .. "')\n"
    end

    val, par_source = getParam("numbering") -- Indicates if number should precede this heading
    numbering = false
    if verify_entry(val, affirm_list) then -- if true/false
        if val == "true" or val == "yes" then
            numbering = true
            if hdg_nums[level] == nil then hdg_nums[level] = 1 end
        else
            numbering = false
            hdg_params["numbering"][global_i] = nil -- Turns off numbering for remaining headings 
        end
    elseif #val > 0 then
        err_msg = err_msg ..
                      "Parameter 'numbering' must be 'true' or 'false'. (Heading '" ..
                      hdg_text .. "')\n"
    end
    if string.find(tostring(hdg.attr), "unnumbered") then -- Allow exception if this heading flagged as not numbered
        numbering = false
    end

    val = hdg_params["number_reset_to"][this_i] -- Reset level number to this value
    if val ~= nil then
        if value(val) > 0 and value(val) <= 5 then -- if number
            number_reset_to = val
            hdg_nums[level] = val
            reset_nums_below(level)
        else
            err_msg = err_msg ..
                          "Value of 'number_reset_to' must be between 1 and 5. (Heading '" ..
                          hdg_text .. "')\n"
        end
    end

    val, par_source = getParam("hdg_sep") -- Label to appear before heading
    if type(val) == "string" and #val < 20 then -- if valid
        hdg_sep = val
    else
        hdg_sep = hdg_params["hdg_sep"][default_i]
        err_msg = err_msg ..
                      "Parameter 'hdg_sep' must be a valid string less than 20 characters. (Heading: '" ..
                      hdg_text .. "')\n"
    end

    val, par_source = getParam("hdg_label_style") -- Label style
    if (val ~= nil and #val > 1) then
        if verify_entry(val, text_styles_list) then
            hdg_label_style = val
            if (hdg_label_style == "bold" or hdg_label_style == "bold-oblique" or
                hdg_label_style == "bold-italic") and FORMAT:match "html" then
                hdg_label_html_style = hdg_label_html_style ..
                                           "font-weight:bold; "
                if hdg_label_style == "bold-oblique" or hdg_label_style ==
                    "bold-italic" then
                    hdg_label_html_style =
                        hdg_label_html_style .. "font-style:italic" .. "; "
                end
            else
                if hdg_label_style == "plain" then
                    hdg_label_style = "normal"
                end
                hdg_label_html_style = hdg_label_html_style .. "font-style:" ..
                                           hdg_label_style .. "; font-weight:" ..
                                           "normal" .. "; "
                hdg_label_docx_style = hdg_label_docx_style ..
                                           docx_hdg_label_styles[hdg_label_style]
                hdg_label_ltx_style = string.gsub(hdg_label_ltx_style, "X",
                                                  ltx_hdg_label_styles[hdg_label_style])
            end
        else
            err_msg = err_msg .. "Bad label style name ('" .. val .. "')" ..
                          par_source
        end
    end

    val, par_source = getParam("hdg_label_size") -- Label text size
    if val ~= nil then
        if verify_entry(val, label_sizes) then
            -- print("Verified: " .. val)
            hdg_label_size = val -- Get label relative font size
            hdg_label_html_style = hdg_label_html_style .. "font-size:" ..
                                       hdg_html_label_sizes[hdg_label_size] ..
                                       "; "
            hdg_label_docx_style = hdg_label_docx_style ..
                                       hdg_docx_label_sizes[hdg_label_size]
            hdg_label_ltx_style = string.gsub(hdg_label_ltx_style, "X",
                                              hdg_ltx_label_sizes[hdg_label_size])
        else
            err_msg = err_msg .. "Bad label size ('" .. val .. "')" ..
                          par_source
        end
    end

    if #err_msg > 0 then
        emsg = "\\textcolor{red}{[ERROR IN HEADING INFORMATION - " .. err_msg ..
                   "]}\n\n"
    else
        emsg = ""
    end

    -- **************************************************************************************************
    -- All entered values have been gathered. Now we process values and prep for heading output.

    print("for hdg_text: " .. hdg_text .. ";\nprev_level: " .. prev_level ..
              "; level: " .. level .. "; numbering: " .. tostring(numbering) ..
              "; hdg_nums[level]: " .. hdg_nums[level])
    if (level <= prev_level or prev_level == 0) and numbering then
        print("Incrementing")
        hdg_nums[level] = hdg_nums[level] + 1 -- Increment section number
        reset_nums_below(level)
    end
    prev_level = level -- Remember previous level
    hdg_lbl = string.gsub(hdg_label, "_", " ") .. " " -- Substitute real spaces
    hdg_label_sep = string.gsub(hdg_sep, "_", " ") -- Enables space char in separator entered as "\_"

    if numbering and #hdg_lbl > 0 then
        if #hdg_label_sep > 0 then -- If specified separator between label and heading
            i, j = string.find(hdg_label_sep, "^%S*")
            -- x = string.sub(hdg_label_sep, 1, 2)
            if i ~= nil then -- If first char(s) of separator are non-space
                label_sep1 = string.sub(hdg_label_sep, i, j) -- Will have same style as label
                label_sep2 = string.sub(hdg_label_sep, j + 1, 50) -- Anything after space has heading style
                if label_sep2 == nil then label_sep2 = "" end
            else
                label_sep1 = ""
                label_sep2 = hdg_label_sep
            end
        else
            label_sep1 = ""
            label_sep2 = ""
        end

        hdg_nm = ""
        if numbering then -- If numbering
            for ptr = level, 1, -1 do
                hdg_nm = tostring(hdg_nums[ptr]) .. "." .. hdg_nm
            end
            hdg_nm = trimdots(hdg_nm)
            if level == 1 then hdg_nm = hdg_nm .. "." end
            print("Hdg lvl: " .. hdg_nm)
        end
    else
        hdg_lbl = ""
        label_sep1 = ""
        label_sep2 = ""
        hdg_nm = ""
    end

    -- *************************************************************************
    -- HTML/Epub/markdown documents prep
    if (FORMAT:match "html" or FORMAT:match "epub" or FORMAT:match "gfm" or
        FORMAT:match "mark.*") then -- For html or markdown documents
        label_sep2 = string.gsub(label_sep2, " ", "&nbsp;") -- Enables more than one space char in separator
        atr = {id = hdg.identifier}
        results = pandoc.RawInline('html',
                                   '<span style="' .. hdg_label_html_style ..
                                       '">' .. hdg_lbl .. hdg_nm .. label_sep1 ..
                                       '</span>' .. label_sep2 .. hdg_text)
        results = pandoc.Header(level, results, hdg.attr)

        -- *************************************************************************
        -- Latex/PDF documents prep
    elseif FORMAT:match "latex" then -- For Latex/PDF documents
        print("Now processing latex/PDF for " .. hdg_text)
        -- hdg_lbl = string.gsub(hdg_label, "_", "~") .. " " -- Substitute real spaces
        label_sep2 = string.gsub(label_sep2, " ", "~") -- Preserve space chars in latex
        -- if numbering ~= prev_numbering or hdg_hits == 1 then -- Only if numbering status changes
        --     print(
        --         "Numbering status changed from " .. tostring(prev_numbering) ..
        --             " to " .. tostring(numbering))
        --     prev_numbering = numbering
        --     if numbering then
        --         set_numbering = "\\setcounter{secnumdepth}{5}" -- turn on section numbering
        --     else
        --         set_numbering = "\\setcounter{secnumdepth}{0}" -- Turn off section numbering
        --         print("Turning off numbering")
        --     end
        -- else
        --     set_numbering = "" -- Otherwise don't set either way
        -- end
        -- print("set_numbering: " .. set_numbering)
        -- -- set_numbering = ""

        if hdg.level < 2 then -- Get header level to determine latex level name
            sec_type = "section"
        elseif hdg.level == 2 then
            sec_type = "subsection"
        elseif hdg.level > 2 then -- Latex doesn't number beyond subsubsection level
            sec_type = "subsubsection"
        end
        if #err_msg > 0 then
            emsg = "\\textcolor{red}{[ERROR IN HEADING INFORMATION - " ..
                       err_msg .. "]}\n\n"
        else
            emsg = ""
        end

        -- results = emsg .. "\\needspace{" .. minlines .. "\\baselineskip}{" ..
        --               '\\hypertarget{' .. el.identifier .. '}{%\n\\' .. sec_type ..
        --               '{' .. stringify(el.c) .. '}\\label{' .. el.identifier ..
        --               '}}' .. "}"

        -- hdg_txt = string.gsub(hdg_label_style, "X",
        --                       hdg_label .. hdg_nm .. label_sep1) .. label_sep2 ..
        --               hdg_text -- Include any style attributes

        -- hdg_txt = "{" .. hdg_txt .. "}"
        -- print("hdg_ltx_label_sizes[hdg_label_size]: " ..
        --           hdg_ltx_label_sizes[hdg_label_size])

        print("hdg_label_style: " .. hdg_label_style)
        print("hdg_label_size: " .. hdg_label_size)
        print('hdg_text: ' .. hdg_text)
        -- print('hdg_txt: ' .. hdg_txt)
        print('hdg_nm: ' .. hdg_nm)
        print('hdg_label_ltx_style: ' .. hdg_label_ltx_style)

        hdg_txt = string.gsub(hdg_label_ltx_style, "X",
                              hdg_lbl .. hdg_nm .. label_sep1) .. label_sep2 ..
                      hdg_text -- Include any style attributes

        -- cap_txt = string.gsub(cap_text_ltx_style, "X",
        --                                            string.gsub(
        --                                                cap_label_ltx_style, "X",
        --                                                cap_lbl .. label_sep1) ..
        --                                                label_sep2 .. cap_text) -- Include any style attributes

        if hdg.level > 0 then -- Cannot be title
            results = -- emsg .. set_numbering .. "\\needspace{" .. keep_with_next ..
            emsg .. "\\needspace{" .. keep_with_next .. "\\baselineskip}{" ..
                '\\hypertarget{' .. hdg.identifier .. '}{%\n\\' .. sec_type ..
                -- '{' .. stringify(hdg.content) .. '}\\label{' .. hdg.identifier ..
                '{' .. hdg_txt .. '}\\label{' .. hdg.identifier .. '}}' .. "}"
            -- return pandoc.RawInline('latex', results)
        end

        print("\n\nResults latex/pdf: " .. results)
        results = pandoc.RawInline('latex', results)

        -- *************************************************************************
        -- DOCX prep
    elseif (FORMAT:match "docx" or FORMAT:match "odt") then -- For WORD DOCX documents
        print("Processing heading: " .. hdg_text)
        if numbering then
            nm_sys = '<w:numPr><w:numId w:val="14"/></w:numPr>' -- w:val number is numbering system
        else
            nm_sys = '<w:numPr><w:numId w:val="0"/></w:numPr>'
        end
        results_cap = '<w:pPr><w:pStyle w:val="Heading' .. level .. '"/>' ..
                          nm_sys .. '</w:pPr><w:bookmarkStart w:id="0" w:name="' ..
                          hdg_nm .. '"/><w:r><w:t>' .. hdg_text ..
                          '</w:t></w:r>'
        print("DOCX results: " .. results_cap)
        results = {
            -- pandoc.RawInline('openxml', results_cap .. docx_hdg_pre), hdg
            pandoc.RawInline('openxml', results_cap)
        }

        -- *************************************************************************
        -- Latex/PDF doc format COMPOSITION
    end
    return results
end

-- **************************************************************************************************
-- Examine param name for any doc-type constraint. If no constraint, simply record into table.
-- If constraint indicated, record in special table used later to override.
function recordParam(name, value, lev, overrides)
    local nam = ""
    local i
    local j
    local doctyp = ""
    local doc_specific = false
    local err = ""
    local alt_doctype = doctype -- Accommodates ability to recognize that pdf docs are processed via latex
    if doctype == "latex" then alt_doctype = "pdf" end
    i, j = string.find(name, ":[_%a]+$") -- Get param without doc constraint
    if i ~= nil then -- If constraint indicated
        nam = string.sub(name, i + 1, j) -- Get name without constraint
        i, j = string.find(name, "[_%a]+:") -- Get doc type constraint
        if i ~= nil then -- If doc type prefix indicated
            doctyp = string.sub(name, i, j - 1)
            if verify_entry(doctyp, doctypes) then -- Ensure doctype prefix valid
                doc_specific = true
                -- print("Verified override for spec with prefix: " .. doctyp ..
                --           "; doctype is " .. doctype)
            else
                err = err .. "Invalid file type prefix ('" .. doctyp .. "') " ..
                          id_source(lev) .. ". \n" -- Invalid
                doctyp = ""
                doc_specific = false
            end
        end
        if (doc_specific == true and
            (doctyp == real_doctype or doctyp == alt_doctype)) then
            table.insert(overrides, {nam, value})
        end
    else -- No doc type constraint
        nam = name
        doc_specific = false
    end
    if verify_entry(nam, valid_hdg_attr_names) == false then
        err = err .. "Bad attribute name ('" .. name .. "') " .. id_source(lev)
        if #err > 0 then print("Found error: " .. err) end
    end
    if doc_specific == false then
        if #err == 0 then -- Only for valid entries
            hdg_params[nam][lev] = value -- Doc type not specified. Save into table
        end
    end
    return err
end

-- Substitute characters so latex doesn't have a cow
function clean_txt_for_ltx(txt)
    txt = string.gsub(txt, "\\", "\\textbackslash ")
    txt = string.gsub(txt, "_", "\\_")
    txt = string.gsub(txt, "%%", "\\%%%%")
    txt = string.gsub(txt, "{", "\\{")
    txt = string.gsub(txt, "}", "\\}")
    txt = string.gsub(txt, "#", "\\#")
    return txt
end

-- Check entry against simple table of allowed values and return true if valid
function verify_entry(e, tbl)
    -- print("tbl: " .. tostring(tbl))
    -- print("tbl length: " .. #tbl)
    local result = false
    local i
    local j
    if e ~= nil then
        for i = 1, #tbl, 1 do
            -- print("examining: " .. tbl[i] .. " against " .. e)
            if tbl[i] == e then
                result = true
                break
            end
        end
    end
    -- print("returning: " .. tostring(result))
    return result
end

-- Override any parameter for which a document-specific parameter is specified
function doctype_override(lev, overrides)
    local ptr = 1
    local done = false
    local nam
    local x
    repeat
        if overrides[ptr] ~= nil then
            nam = overrides[ptr][1]
            hdg_params[nam][lev] = overrides[ptr][2] -- Override non-doc-specific value
        end
        ptr = ptr + 1
    until ptr > #overrides
end

-- Gather key/value pairs from meta geometry
function getGeometries(params)
    local key
    local value
    local gVars = {} -- init
    local i
    local j
    local ptr = 1 -- Init counter
    repeat
        i, j, key, value = string.find(params, "(%a+)%s*=%s*([%w.]+)", ptr)
        if i == nil then return gVars end
        gVars[key] = value
        ptr = j + 1
    until (key == nil)
    -- return
end

-- Character escaping
function escape(s, in_attribute)
    return s:gsub('[<>&"\']', function(x)
        if x == '<' then
            return '&lt;'
        elseif x == '>' then
            return '&gt;'
        elseif x == '&' then
            return '&amp;'
        elseif in_attribute and x == '"' then
            return '&quot;'
        elseif in_attribute and x == "'" then
            return '&#39;'
        else
            return x
        end
    end)
end

-- Convert an attributes table into string for HTML tags
function attributes(attr)
    local attr_table = {}
    for x, y in pairs(attr) do
        if y and y ~= '' then
            table.insert(attr_table, ' ' .. x .. '="' .. escape(y, true) .. '"')
        end
    end
    return table.concat(attr_table)
end

-- Get value for specified parameter
function getParam(p)
    local result
    local lev
    local source -- Identify source in case of error with this param
    -- print("this_i: " .. this_i)
    if hdg_params[p][this_i] ~= nil then
        lev = this_i -- Remember level
        result = hdg_params[p][lev]
    elseif hdg_params[p][global_i] ~= nil then
        lev = global_i
        result = hdg_params[p][lev]
    elseif hdg_params[p][default_i] ~= nil then
        lev = default_i
        result = hdg_params[p][lev]
    else
        -- result = nil
        result = ""
    end
    print(
        "Got val for p: " .. p .. " of: " .. tostring(result) .. " from lev " ..
            tostring(lev))
    return result, id_source(lev)
end

function id_source(lev) -- Return string that identifies source of parameter issue
    if lev == global_i then
        source = " in markdown file Meta 'sectionator' statement. \n"
    elseif lev == this_i then
        source = " specified in markdown file for heading '" .. hdg_text ..
                     "'. \n"
    else
        source = " as default value"
    end
    return source
end

-- Return html padding style. Defaults will be used unless overriding spec supplied for a position (top, right, bottom, left)
function htmlPad(pad_tbl, p_top, p_right, p_bottom, p_left)
    local p_string = "padding: "
    local p = {p_top, p_right, p_bottom, p_left}
    local i
    local j
    for i = 1, 4, 1 do
        -- print("p[i]: " .. p[i])
        if (p[i] ~= nil and p[i] ~= '') then pad_tbl[i] = p[i] end
    end
    for i = 1, 4, 1 do p_string = p_string .. pad_tbl[i] .. "px " end
    return (p_string)
end

function trim(s) return s:match "^%s*(.-)%s*$" end

function trimdots(s) return s:match "^%.*(.-)%s*%.$" end
-- function trimdots(s) return s end

-- **************************************************************************************************
-- Conversion functions

function inchesToTwips(inches) return (inches * twips_per_in) end

function inchesToEMUs(inches) return (inches * emu_per_in) end

function inchesToPixels(inches) return (inches * pixels_per_in) end

function dimToInchesInteger(val) -- Convert any dimension value into inches integer
    return math.floor(dimToInches(val))
end

function dimToInches(val) -- Convert any dimension value into inches
    -- print("DIMTOINCHES got val: " .. tostring(val))
    local i
    local j
    local val_dim
    local err = ""
    -- print("VALUE: " .. tostring(val))
    i, j = string.find(val, "[%d%.]+") -- Get number
    if i ~= nil then -- If number specified
        val_num = string.sub(val, i, j)
        if string.find(val, "%%") then -- If expressed in percentage
            val_in = tonumber(val_num) / 100 * pg_text_width
            val_dim = "%"
        else
            i, j = string.find(val, "[%a]+") -- Get dimension
            if i ~= nil then
                val_dim = string.sub(val, i, j)
                if verify_entry(val_dim, dims) then
                    if string.find(val_dim, "in") then -- If expressed in inches
                        val_in = tonumber(val_num) -- Get value in inches
                    elseif string.find(val_dim, "px") then -- If expressed in pixels
                        val_in = tonumber(val_num) / pixels_per_in -- Get value in inches
                    elseif string.find(val_dim, "cm") then -- If expressed in centimeters
                        val_in = tonumber(val_num) / cm_per_in -- Get value in inches
                    elseif string.find(val_dim, "mm") then -- If expressed in milimeters
                        val_in = tonumber(val_num) / mm_per_in -- Get value in inches
                    end
                else
                    err = "Bad dimension ('" .. val .. "') specified "
                end
            else
                err = "No dimension ('" .. val .. "') indicated "
                val_in = 0
            end
        end
    else
        val_in = 0
        err = "No value ('" .. val .. "') specified "
    end
    return val_in, err
end

-- Get docx vertical padding, to which supplied value is added
function get_docx_padding_v(val)
    if val ~ nil then val = 0 end
    return (docx_padding_v + val) * twips_per_in
end

-- *************************************************************************
--[[
Get heading Size
By: MikuAuahDark
Allows you to get heading/video size from most files.
Supported heading/Video Files(by priority order):
1. Portable Network Graphics
2. Windows Bitmap
3. JPEG
4. GIF
5. Photoshop Document
6. Truevision TGA
7. JPEG XR/TIFF*
8. MP4
9. AVI
(*) = experimental
]]
function GetheadingWidthHeight(file)
    local file = string.gsub(file, "%%20", " ") -- Remove any excaped spaces
    local fileinfo = type(file)
    if type(file) == "string" then
        file = assert(io.open(file, "rb"))
    else
        fileinfo = file:seek("cur")
    end
    local function refresh()
        if type(fileinfo) == "number" then
            file:seek("set", fileinfo)
        else
            file:close()
        end
    end
    local width, height = 0, 0
    file:seek("set", 1)
    -- Detect if PNG
    if file:read(3) == "PNG" then
        --[[
			The strategy is
			1. Seek to position 0x10
			2. Get value in big-endian order
		]]
        file:seek("set", 16)
        local widthstr, heightstr = file:read(4), file:read(4)
        if type(fileinfo) == "number" then
            file:seek("set", fileinfo)
        else
            file:close()
        end
        width =
            widthstr:sub(1, 1):byte() * 16777216 + widthstr:sub(2, 2):byte() *
                65536 + widthstr:sub(3, 3):byte() * 256 +
                widthstr:sub(4, 4):byte()
        height = heightstr:sub(1, 1):byte() * 16777216 +
                     heightstr:sub(2, 2):byte() * 65536 +
                     heightstr:sub(3, 3):byte() * 256 +
                     heightstr:sub(4, 4):byte()
        return width, height
    end
    file:seek("set")
    -- Detect if BMP
    if file:read(2) == "BM" then
        --[[ 
			The strategy is:
			1. Seek to position 0x12
			2. Get value in little-endian order
		]]
        file:seek("set", 18)
        local widthstr, heightstr = file:read(4), file:read(4)
        refresh()
        width =
            widthstr:sub(4, 4):byte() * 16777216 + widthstr:sub(3, 3):byte() *
                65536 + widthstr:sub(2, 2):byte() * 256 +
                widthstr:sub(1, 1):byte()
        height = heightstr:sub(4, 4):byte() * 16777216 +
                     heightstr:sub(3, 3):byte() * 65536 +
                     heightstr:sub(2, 2):byte() * 256 +
                     heightstr:sub(1, 1):byte()
        return width, height
    end
    -- Detect if JPG/JPEG
    file:seek("set")
    if file:read(2) == "\255\216" then
        --[[
			The strategy is
			1. Find necessary markers
			2. Store biggest value in variable
			3. Return biggest value
		]]
        local lastb, curb = 0, 0
        local xylist = {}
        local sstr = file:read(1)
        while sstr ~= nil do
            lastb = curb
            curb = sstr:byte()
            if (curb == 194 or curb == 192) and lastb == 255 then
                file:seek("cur", 3)
                local sizestr = file:read(4)
                local h = sizestr:sub(1, 1):byte() * 256 +
                              sizestr:sub(2, 2):byte()
                local w = sizestr:sub(3, 3):byte() * 256 +
                              sizestr:sub(4, 4):byte()
                if w > width and h > height then
                    width = w
                    height = h
                end
            end
            sstr = file:read(1)
        end
        if width > 0 and height > 0 then
            refresh()
            return width, height
        end
    end
    file:seek("set")
    -- Detect if GIF
    if file:read(4) == "GIF8" then
        --[[
			The strategy is
			1. Seek to 0x06 position
			2. Extract value in little-endian order
		]]
        file:seek("set", 6)
        width, height = file:read(1):byte() + file:read(1):byte() * 256,
                        file:read(1):byte() + file:read(1):byte() * 256
        refresh()
        return width, height
    end
    -- More heading support
    file:seek("set")
    -- Detect if Photoshop Document
    if file:read(4) == "8BPS" then
        --[[
			The strategy is
			1. Seek to position 0x0E
			2. Get value in big-endian order
		]]
        file:seek("set", 14)
        local heightstr, widthstr = file:read(4), file:read(4)
        refresh()
        width =
            widthstr:sub(1, 1):byte() * 16777216 + widthstr:sub(2, 2):byte() *
                65536 + widthstr:sub(3, 3):byte() * 256 +
                widthstr:sub(4, 4):byte()
        height = heightstr:sub(1, 1):byte() * 16777216 +
                     heightstr:sub(2, 2):byte() * 65536 +
                     heightstr:sub(3, 3):byte() * 256 +
                     heightstr:sub(4, 4):byte()
        return width, height
    end
    file:seek("end", -18)
    -- Detect if Truevision TGA file
    if file:read(10) == "TRUEVISION" then
        --[[
			The strategy is
			1. Seek to position 0x0C
			2. Get heading width and height in little-endian order
		]]
        file:seek("set", 12)
        width = file:read(1):byte() + file:read(1):byte() * 256
        height = file:read(1):byte() + file:read(1):byte() * 256
        refresh()
        return width, height
    end
    file:seek("set")
    -- Detect if JPEG XR/Tagged heading File (Format)
    if file:read(2) == "II" then
        -- It would slow, tell me how to get it faster
        --[[
			The strategy is
			1. Read all file contents
			2. Find "Btomlong" and "Rghtlong" string
			3. Extract values in big-endian order(strangely, II stands for Intel byte ordering(little-endian) but it's in big-endian)
		]]
        temp = file:read("*a")
        btomlong = {temp:find("Btomlong")}
        rghtlong = {temp:find("Rghtlong")}
        if #btomlong == 2 and #rghtlong == 2 then
            heightstr = temp:sub(btomlong[2] + 1, btomlong[2] + 5)
            widthstr = temp:sub(rghtlong[2] + 1, rghtlong[2] + 5)
            refresh()
            width = widthstr:sub(1, 1):byte() * 16777216 +
                        widthstr:sub(2, 2):byte() * 65536 +
                        widthstr:sub(3, 3):byte() * 256 +
                        widthstr:sub(4, 4):byte()
            height = heightstr:sub(1, 1):byte() * 16777216 +
                         heightstr:sub(2, 2):byte() * 65536 +
                         heightstr:sub(3, 3):byte() * 256 +
                         heightstr:sub(4, 4):byte()
            return width, height
        end
    end
    -- Video support
    file:seek("set", 4)
    -- Detect if MP4
    if file:read(7) == "ftypmp4" then
        --[[
			The strategy is
			1. Seek to 0xFB
			2. Get value in big-endian order
		]]
        file:seek("set", 0xFB)
        local widthstr, heightstr = file:read(4), file:read(4)
        refresh()
        width =
            widthstr:sub(1, 1):byte() * 16777216 + widthstr:sub(2, 2):byte() *
                65536 + widthstr:sub(3, 3):byte() * 256 +
                widthstr:sub(4, 4):byte()
        height = heightstr:sub(1, 1):byte() * 16777216 +
                     heightstr:sub(2, 2):byte() * 65536 +
                     heightstr:sub(3, 3):byte() * 256 +
                     heightstr:sub(4, 4):byte()
        return width, height
    end
    file:seek("set", 8)
    -- Detect if AVI
    if file:read(3) == "AVI" then
        file:seek("set", 0x40)
        width = file:read(1):byte() + file:read(1):byte() * 256 +
                    file:read(1):byte() * 65536 + file:read(1):byte() * 16777216
        height = file:read(1):byte() + file:read(1):byte() * 256 +
                     file:read(1):byte() * 65536 + file:read(1):byte() *
                     16777216
        refresh()
        return width, height
    end
    refresh()
    return nil
end

-- *************************************************************************
-- Define filter with sequence
return {
    traverse = 'topdown',
    {Meta = Meta}, -- Must be first
    {Code = Code},
    {CodeBlock = CodeBlock},
    {Header = Header},
    {heading = heading}
}
