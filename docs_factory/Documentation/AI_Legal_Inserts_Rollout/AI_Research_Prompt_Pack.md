# AI Research Prompt Pack

## Objective
Use AI to perform jurisdiction-specific legal source research and then synthesize brief/full inserts by topic_key.

## Prompt 1: Source Discovery and Ranking
Use this per queue row from ai_research_queue.csv.

Input:
- jurisdiction_key: {{jurisdiction_key}}
- country/region labels: {{country_label}} / {{region_label}}
- topic_key: {{topic_key}}
- topic description: {{topic_description}}
- authority_type_expected: {{authority_type_expected}}
- fallback policy: {{fallback_policy}}

Instructions:
1. Identify the most authoritative legal source(s) relevant to this jurisdiction and topic.
2. Prefer binding authority (statute/regulation/case/official government guidance) where available.
3. If no binding authority can be found, return source_found=no and recommend fallback layer behavior.
4. Provide 1-3 candidate sources ranked by authority.
5. Return concise rationale for each candidate.

Required output fields:
- source_found: yes|no
- source_citation
- source_url
- source_notes
- confidence: high|medium|low
- fallback_recommendation

## Prompt 2: Insert Synthesis (Brief/Full)
Only run when source_found=yes (or for approved best-practice sources in global/default).

Input:
- current brief text (if any)
- current full text (if any)
- selected source citation + source excerpt
- jurisdiction_key
- topic_key + topic description
- target_layer

Instructions:
1. Produce a concise brief insert for inline use.
2. Produce a fuller explanatory insert for section use.
3. Keep language practical for volunteer directors.
4. Avoid legal advice phrasing; present compliance-oriented governance guidance.
5. If source does not support claim, do not invent.

Required output:
- draft_brief
- draft_full
- synthesis_notes
- confidence

## Prompt 3: No-Authority Handling
Use when source_found=no.

Instructions:
1. Confirm no strong local/country/federal authority was found.
2. Recommend blank local insert to allow fallback.
3. Suggest whether global/default best-practice text is sufficient as-is.

Required output:
- source_found=no
- rationale_no_authority
- fallback_layer_to_use
- human_review_note

## Recording Back to Queue
Update per-row columns:
- source_found
- source_citation
- source_url
- source_notes
- draft_brief_status
- draft_full_status
- review_status
- last_updated

## Guardrails
- Never fabricate citations, URLs, or statutory text.
- If authority is uncertain, set confidence=low and mark for human validation.
- Prefer official or primary sources over commentary.
