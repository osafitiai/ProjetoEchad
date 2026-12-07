import React, { useEffect, useRef, useState } from 'react';
import { EditorContent, useEditor } from '@tiptap/react';
import StarterKit from '@tiptap/starter-kit';
import Placeholder from '@tiptap/extension-placeholder';
import TaskList from '@tiptap/extension-task-list';
import TaskItem from '@tiptap/extension-task-item';
import { Table } from '@tiptap/extension-table';
import { TableRow } from '@tiptap/extension-table-row';
import { TableCell } from '@tiptap/extension-table-cell';
import { TableHeader } from '@tiptap/extension-table-header';
import Image from '@tiptap/extension-image';
import {
  Bold,
  CheckSquare,
  Code,
  Heading1,
  Heading2,
  Heading3,
  ImagePlus,
  Italic,
  List,
  ListOrdered,
  Table as TableIcon,
} from 'lucide-react';
import { api } from '../../services/api';
import { DocumentItem } from './types';

interface DocumentEditorProps {
  document: DocumentItem;
  onUpdated: (doc: DocumentItem) => void;
}

export function DocumentEditor({ document, onUpdated }: DocumentEditorProps) {
  const [title, setTitle] = useState(document.title);
  const [saveState, setSaveState] = useState<'idle' | 'saving' | 'saved' | 'error'>('idle');
  const debounceRef = useRef<number | null>(null);
  const fileInputRef = useRef<HTMLInputElement | null>(null);
  const updatedAtRef = useRef<string>(document.updated_at);

  const initialContent = (() => {
    try {
      const parsed = JSON.parse(document.content_json || '{}');
      if (parsed && parsed.type === 'doc') return parsed;
    } catch {
      // fallback
    }
    return { type: 'doc', content: [{ type: 'paragraph' }] };
  })();

  const editor = useEditor({
    extensions: [
      StarterKit,
      Placeholder.configure({ placeholder: 'Comece a escrever seu documento...' }),
      TaskList,
      TaskItem.configure({ nested: true }),
      Table.configure({ resizable: true }),
      TableRow,
      TableHeader,
      TableCell,
      Image,
    ],
    content: initialContent,
    editorProps: {
      attributes: {
        class:
          'prose prose-invert prose-sm sm:prose-base max-w-none focus:outline-none min-h-[380px] text-slate-100',
      },
    },
    onUpdate: ({ editor: ed }) => {
      scheduleSave(title, ed.getJSON());
    },
  });

  useEffect(() => {
    setTitle(document.title);
    updatedAtRef.current = document.updated_at;
    setSaveState('idle');
    if (editor) {
      try {
        const parsed = JSON.parse(document.content_json || '{}');
        if (parsed && parsed.type === 'doc') {
          editor.commands.setContent(parsed);
          return;
        }
      } catch {
        // fallback
      }
      editor.commands.setContent({ type: 'doc', content: [{ type: 'paragraph' }] });
    }
  }, [document.id]);

  function scheduleSave(nextTitle: string, nextContent: unknown) {
    if (debounceRef.current) {
      window.clearTimeout(debounceRef.current);
    }
    setSaveState('saving');
    debounceRef.current = window.setTimeout(async () => {
      try {
        const res = await api.put<{ ok: boolean; data: DocumentItem }>(`/documents/${document.id}`, {
          title: nextTitle.trim() || 'Sem título',
          content_json: JSON.stringify(nextContent),
          updated_at: updatedAtRef.current,
        });
        if (res.data.ok) {
          updatedAtRef.current = res.data.data.updated_at;
          onUpdated(res.data.data);
          setSaveState('saved');
        }
      } catch {
        setSaveState('error');
      }
    }, 1500);
  }

  function handleTitleChange(val: string) {
    setTitle(val);
    if (editor) {
      scheduleSave(val, editor.getJSON());
    }
  }

  async function handleImageUpload(e: React.ChangeEvent<HTMLInputElement>) {
    const file = e.target.files?.[0];
    if (!file || !editor) return;

    const formData = new FormData();
    formData.append('file', file);

    try {
      const res = await api.post<{ ok: boolean; data: { url: string } }>(
        '/documents/upload',
        formData,
        { headers: { 'Content-Type': 'multipart/form-data' } }
      );
      if (res.data.ok && res.data.data.url) {
        const apiBase = (import.meta.env.VITE_API_URL || 'http://localhost:8000/api').replace(/\/api\/?$/, '');
        editor.chain().focus().setImage({ src: `${apiBase}${res.data.data.url}` }).run();
      }
    } finally {
      e.target.value = '';
    }
  }

  if (!editor) return null;

  return (
    <div className="bg-slate-900 border border-slate-800 rounded-xl flex flex-col h-full overflow-hidden">
      {/* Barra de ferramentas */}
      <div className="px-4 py-2.5 border-b border-slate-800 flex flex-wrap items-center justify-between gap-2 bg-slate-950/40">
        <div className="flex flex-wrap items-center gap-1">
          <button
            type="button"
            onClick={() => editor.chain().focus().toggleHeading({ level: 1 }).run()}
            className={`p-1.5 rounded hover:bg-slate-800 cursor-pointer ${
              editor.isActive('heading', { level: 1 }) ? 'bg-indigo-600 text-white' : 'text-slate-300'
            }`}
            title="Título 1"
          >
            <Heading1 className="w-4 h-4" />
          </button>
          <button
            type="button"
            onClick={() => editor.chain().focus().toggleHeading({ level: 2 }).run()}
            className={`p-1.5 rounded hover:bg-slate-800 cursor-pointer ${
              editor.isActive('heading', { level: 2 }) ? 'bg-indigo-600 text-white' : 'text-slate-300'
            }`}
            title="Título 2"
          >
            <Heading2 className="w-4 h-4" />
          </button>
          <button
            type="button"
            onClick={() => editor.chain().focus().toggleHeading({ level: 3 }).run()}
            className={`p-1.5 rounded hover:bg-slate-800 cursor-pointer ${
              editor.isActive('heading', { level: 3 }) ? 'bg-indigo-600 text-white' : 'text-slate-300'
            }`}
            title="Título 3"
          >
            <Heading3 className="w-4 h-4" />
          </button>
          <div className="w-px h-4 bg-slate-800 mx-1" />
          <button
            type="button"
            onClick={() => editor.chain().focus().toggleBold().run()}
            className={`p-1.5 rounded hover:bg-slate-800 cursor-pointer ${
              editor.isActive('bold') ? 'bg-indigo-600 text-white' : 'text-slate-300'
            }`}
            title="Negrito"
          >
            <Bold className="w-4 h-4" />
          </button>
          <button
            type="button"
            onClick={() => editor.chain().focus().toggleItalic().run()}
            className={`p-1.5 rounded hover:bg-slate-800 cursor-pointer ${
              editor.isActive('italic') ? 'bg-indigo-600 text-white' : 'text-slate-300'
            }`}
            title="Itálico"
          >
            <Italic className="w-4 h-4" />
          </button>
          <div className="w-px h-4 bg-slate-800 mx-1" />
          <button
            type="button"
            onClick={() => editor.chain().focus().toggleBulletList().run()}
            className={`p-1.5 rounded hover:bg-slate-800 cursor-pointer ${
              editor.isActive('bulletList') ? 'bg-indigo-600 text-white' : 'text-slate-300'
            }`}
            title="Lista com marcadores"
          >
            <List className="w-4 h-4" />
          </button>
          <button
            type="button"
            onClick={() => editor.chain().focus().toggleOrderedList().run()}
            className={`p-1.5 rounded hover:bg-slate-800 cursor-pointer ${
              editor.isActive('orderedList') ? 'bg-indigo-600 text-white' : 'text-slate-300'
            }`}
            title="Lista numerada"
          >
            <ListOrdered className="w-4 h-4" />
          </button>
          <button
            type="button"
            onClick={() => editor.chain().focus().toggleTaskList().run()}
            className={`p-1.5 rounded hover:bg-slate-800 cursor-pointer ${
              editor.isActive('taskList') ? 'bg-indigo-600 text-white' : 'text-slate-300'
            }`}
            title="Checklist"
          >
            <CheckSquare className="w-4 h-4" />
          </button>
          <button
            type="button"
            onClick={() => editor.chain().focus().toggleCodeBlock().run()}
            className={`p-1.5 rounded hover:bg-slate-800 cursor-pointer ${
              editor.isActive('codeBlock') ? 'bg-indigo-600 text-white' : 'text-slate-300'
            }`}
            title="Bloco de código"
          >
            <Code className="w-4 h-4" />
          </button>
          <button
            type="button"
            onClick={() =>
              editor.chain().focus().insertTable({ rows: 3, cols: 3, withHeaderRow: true }).run()
            }
            className="p-1.5 rounded hover:bg-slate-800 text-slate-300 cursor-pointer"
            title="Inserir tabela 3x3"
          >
            <TableIcon className="w-4 h-4" />
          </button>
          <button
            type="button"
            onClick={() => fileInputRef.current?.click()}
            className="p-1.5 rounded hover:bg-slate-800 text-slate-300 cursor-pointer"
            title="Enviar imagem"
          >
            <ImagePlus className="w-4 h-4" />
          </button>
          <input
            ref={fileInputRef}
            type="file"
            accept="image/jpeg,image/png,image/webp"
            onChange={handleImageUpload}
            className="hidden"
          />
        </div>

        <span className="text-xs text-slate-400">
          {saveState === 'saving' && 'Salvando...'}
          {saveState === 'saved' && 'Salvo agora'}
          {saveState === 'error' && 'Erro ao salvar'}
        </span>
      </div>

      {/* Área estilo Notion */}
      <div className="flex-1 overflow-y-auto p-6 md:p-10 max-w-4xl w-full mx-auto space-y-6">
        <input
          type="text"
          value={title}
          onChange={(e) => handleTitleChange(e.target.value)}
          placeholder="Título do documento..."
          className="w-full bg-transparent text-3xl font-bold text-slate-100 placeholder-slate-600 focus:outline-none"
        />
        <EditorContent editor={editor} />
      </div>
    </div>
  );
}
