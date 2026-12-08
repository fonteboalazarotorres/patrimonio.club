# API

Todos os endpoints respondem JSON.

| Método | Rota | Acesso | Função |
|---|---|---|---|
| GET | `/api/health` | Público | Verifica API e banco |
| POST | `/api/applications` | Público | Envia candidatura |
| POST | `/api/login` | Público | Autentica e define cookie |
| GET | `/api/me` | Autenticado | Retorna usuário atual |
| POST | `/api/logout` | Autenticado | Revoga sessão |
| GET | `/api/admin/applications` | Admin | Lista candidaturas |
| POST | `/api/admin/applications/{id}/decision` | Admin | Aprova, rejeita ou pede informações |

Exemplo candidatura:

```json
{
  "name": "Nome completo",
  "email": "pessoa@example.com",
  "country": "Brasil",
  "profession": "Technology",
  "occupation": "Developer",
  "interests": "Global markets",
  "reason": "Motivação da candidatura"
}
```

Exemplo decisão:

```json
{ "status": "approved", "note": "Aprovado em revisão interna." }
```

Aprovação cria usuário `invited` e membership `pending_activation`; o fluxo de ativação por convite ainda não está incluído. A rota não envia e-mail nesta etapa.
