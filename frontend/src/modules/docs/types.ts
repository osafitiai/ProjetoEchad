export type DocumentType = 'documento' | 'quadro_visual';

export interface DocumentItem {
  id: string;
  tenant_id: string;
  workspace_id: string;
  author_id: string | null;
  author_name?: string | null;
  title: string;
  doc_type: DocumentType;
  content_json?: string;
  created_at: string;
  updated_at: string;
}
